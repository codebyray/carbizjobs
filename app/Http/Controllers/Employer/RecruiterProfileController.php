<?php

namespace App\Http\Controllers\Employer;

use App\Actions\ContactCandidate;
use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\HiringMember;
use App\Models\RecruiterProfile;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecruiterProfileController
{
    public function store(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80', ContactCandidate::NO_CONTACT_DETAILS, 'not_regex:/\bverified\b/i'],
            'intro' => ['nullable', 'string', 'max:300', ContactCandidate::NO_CONTACT_DETAILS],
            'consent' => ['accepted'],
        ], ['title.not_regex' => 'Use a job title without verification claims or contact details.',
            'intro.not_regex' => 'Leave out phone numbers, email addresses and links.']);

        $owner = DB::transaction(function () use ($request, $company, $data) {
            $person = User::lockForUpdate()->findOrFail($request->user()->id);
            $business = Employer::where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($company);
            $owner = $business->user_id === $person->id;
            if ($owner) {
                abort_unless($person->can('company.own.update'), 403);
            } else {
                $seat = HiringMember::availableTo($person)->recruiters()->where('employer_id', $company)->lockForUpdate()->firstOrFail();
            }
            if (RecruiterProfile::where('employer_id', $company)->where('user_id', $person->id)->exists()) {
                throw ValidationException::withMessages(['title' => 'Remove your existing profile before submitting a replacement.']);
            }
            validator(['name' => $person->name], ['name' => ['required', ContactCandidate::NO_CONTACT_DETAILS]],
                ['name.not_regex' => 'Remove contact details from your account name before sharing it.'])->validate();

            $identity = RecruiterProfile::forceCreate([
                'employer_id' => $company, 'owner_id' => $business->user_id, 'user_id' => $person->id,
                'hiring_member_id' => $seat->id ?? null, 'name' => $person->name, 'title' => $data['title'],
                'intro' => $data['intro'] ?? null, 'approved_at' => $owner ? now() : null,
            ]);
            if (! $owner) {
                NoticeCenter::send($business->user, NoticeTopic::HiringTeam, 'Recruiter profile awaiting approval',
                    'Review a team member’s proposed candidate-facing profile.', 'employer.teams.index', ['company' => $company],
                    context: ['recruiter' => $identity->id, 'pending' => true]);
            }

            return $owner;
        }, 3);

        return back()->with('notice', $owner ? 'Owner profile published.' : 'Recruiter profile sent for approval.');
    }

    public function approve(Request $request, int $profile): RedirectResponse
    {
        DB::transaction(function () use ($request, $profile) {
            $identity = RecruiterProfile::eligible()->where('owner_id', $request->user()->id)
                ->where('user_id', '!=', $request->user()->id)->whereNotNull('hiring_member_id')
                ->whereNull('approved_at')->lockForUpdate()->findOrFail($profile);
            $identity->approved_at = now();
            $identity->save();
            NoticeCenter::send($identity->user, NoticeTopic::HiringTeam, 'Recruiter profile approved',
                'Your company authorized your profile for recruiting.', 'employer.teams.index',
                context: ['recruiter' => $identity->id, 'pending' => false]);
        }, 3);

        return back()->with('notice', 'Recruiter profile approved.');
    }

    public function remove(Request $request, int $profile): RedirectResponse
    {
        $viewer = $request->user();
        DB::transaction(function () use ($viewer, $profile) {
            $identity = RecruiterProfile::where(fn ($q) => $q->where('user_id', $viewer->id)
                ->when($viewer->can('company.own.update'), fn ($q) => $q->orWhere(fn ($owned) => $owned
                    ->where('owner_id', $viewer->id)->whereHas('company', fn ($company) => $company->where('user_id', $viewer->id)))))
                ->lockForUpdate()->findOrFail($profile);
            $identity->delete();
        });

        return back()->with('notice', 'Recruiter profile removed. Team access is unchanged.');
    }
}
