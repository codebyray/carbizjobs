<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\HiringMember;
use App\Models\User;
use App\Services\CompanyEntitlements;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class HiringTeamController
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $input = $request->validate(['company' => 'nullable|integer|min:1']);
        $companies = $viewer->employers()->where('status', EmployerStatus::Active)->orderBy('name')->get();
        $company = isset($input['company']) ? $companies->find($input['company']) ?? abort(404) : $companies->first();
        $company?->load(['ownerIdentity', 'currentVerification']);
        $members = $company?->hiringMembers()->where('owner_id', $viewer->id)->with(['user:id,name,email', 'recruiterProfile'])->latest('id')->get() ?? collect();
        $teams = HiringMember::availableTo($viewer)->where(fn ($q) => $q->whereNotNull('accepted_at')->orWhere('expires_at', '>', now()))
            ->with(['company.user:id,name', 'company.currentVerification', 'recruiterProfile'])->latest('id')->get();

        return view('employer.teams', compact('companies', 'company', 'members', 'teams'));
    }

    public function invite(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'role' => ['required', Rule::in(array_keys(HiringMember::ROLES))]]);
        $owner = $request->user();
        DB::transaction(function () use ($owner, $company, $data) {
            $business = $owner->employers()->where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($company);
            $recipient = User::activePortalMember('employer', ...HiringMember::PERMISSIONS)->where('email', strtolower($data['email']))->first();
            if (! $recipient || $recipient->is($owner)) {
                throw ValidationException::withMessages(['email' => 'Use another verified employer account with pipeline access.']);
            }
            $existing = $business->hiringMembers()->where('owner_id', $owner->id)->where('user_id', $recipient->id)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->accepted_at || $existing->expires_at->isFuture()) {
                    throw ValidationException::withMessages(['email' => 'This person is already on the team or has a pending invitation.']);
                }
                $existing->delete();
            }
            (new CompanyEntitlements($business))->requireSeat();
            $member = $business->hiringMembers()->forceCreate(['user_id' => $recipient->id, 'owner_id' => $owner->id,
                'role' => $data['role'], 'expires_at' => now()->addDays(7)]);
            NoticeCenter::send($recipient, NoticeTopic::HiringTeam, 'Hiring team invitation',
                'You have been invited to join the hiring team at '.$business->name.'. Review your role within seven days.',
                'employer.teams.index', context: ['invitation' => $member->id]);
        });

        return to_route('employer.teams.index', ['company' => $company])->with('notice', 'Hiring team invitation created.');
    }

    public function accept(Request $request, int $member): RedirectResponse
    {
        DB::transaction(function () use ($request, $member) {
            $pending = HiringMember::availableTo($request->user())->pending()->whereKey($member);
            $company = Employer::whereIn('id', (clone $pending)->select('employer_id'))->lockForUpdate()->firstOrFail();
            $invite = $pending->where('employer_id', $company->id)->lockForUpdate()->firstOrFail();
            (new CompanyEntitlements($company))->requireSeat(accepting: true);
            $invite->accepted_at = now();
            $invite->save();
        });

        return to_route('employer.teams.index')->with('notice', 'You joined the hiring team.');
    }

    public function role(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(HiringMember::ROLES))]]);
        DB::transaction(function () use ($request, $member, $data) {
            $seat = HiringMember::where('owner_id', $request->user()->id)->whereHas('company', fn ($q) => $q
                ->where('user_id', $request->user()->id)->where('status', EmployerStatus::Active))
                ->whereNotNull('accepted_at')->lockForUpdate()->findOrFail($member);
            $seat->role = $data['role'];
            $seat->save();
            if ($seat->role === 'viewer') {
                $seat->releaseAssignments($request->user());
            }
        }, 3);

        return back()->with('notice', 'Team role updated.');
    }

    public function remove(Request $request, int $member): RedirectResponse
    {
        DB::transaction(function () use ($request, $member) {
            $viewer = $request->user();
            $seat = HiringMember::where(fn ($q) => $q->where('user_id', $viewer->id)
                ->when($viewer->can('company.own.update'), fn ($q) => $q->orWhere(fn ($owned) => $owned
                    ->where('owner_id', $viewer->id)->whereHas('company', fn ($company) => $company->where('user_id', $viewer->id)))))
                ->lockForUpdate()->findOrFail($member);
            $seat->releaseAssignments($request->user());
            $seat->delete();
        }, 3);

        return back()->with('notice', 'Hiring team access removed.');
    }
}
