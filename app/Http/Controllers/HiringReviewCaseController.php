<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\HiringReviewCase;
use App\Services\HiringFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class HiringReviewCaseController
{
    private const PROFILE_FIELDS = [
        'employer_reputations.id', 'employer_id', 'owner_id', 'business_name', 'on_hold',
        'published', 'published_response', 'version', 'response_version',
    ];

    public function index(Request $request): Response
    {
        $company = $request->filled('company')
            ? Employer::publicCareers()->findOrFail($request->integer('company')) : null;
        $cases = HiringReviewCase::where('requester_id', $request->user()->id)->latest('updated_at')->latest('id')->paginate(10);

        return response()->view('hiring-review-cases', ['staff' => false, 'company' => $company, 'cases' => $cases])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $company): RedirectResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($request, $company, $user) {
            $business = Employer::where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($company);
            $owner = $business->user_id === $user->id;
            if ($owner) {
                abort_unless($user->can(['employer-portal', 'company.own.view', 'company.own.update']), 403);
            } else {
                abort_unless(Employer::publicCareers()->whereKey($company)->exists()
                    || ($user->can(['candidate-portal', 'applications.own.view'])
                        && HiringFeedback::opportunities($user)->where('company.id', $company)->exists()), 404);
            }

            $data = $request->validate([
                'reason' => ['required', 'string', Rule::in(array_keys($owner ? HiringReviewCase::DISPUTES : HiringReviewCase::REPORTS))],
                'details' => 'required|string|min:20|max:1500',
            ]);
            if (HiringReviewCase::where('requester_id', $user->id)->where('employer_id', $company)
                ->where('reason', $data['reason'])->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['reason' => 'You already have an open case for this concern.']);
            }

            // Do not look up an individual rating or put an application, receipt or job on the case.
            $profile = $this->profile($company);
            $case = new HiringReviewCase;
            $case->employer_id = $company;
            $case->business_name = $business->name;
            $case->owner_id = $business->user_id;
            $case->requester_id = $user->id;
            $case->reason = $data['reason'];
            $case->evidence = [
                'held' => $profile?->on_hold ? $profile->responseToken() : null,
                'ratings' => $profile?->published, 'response' => $profile?->published_response,
            ];
            $case->record('filed', $data['details']);
        }, 3);

        return to_route('disputes.ratings.index')->with('notice', 'Your case was sent privately to the review team.');
    }

    public function appeal(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['details' => 'required|string|min:20|max:1500', 'version' => 'required|integer']);
        DB::transaction(function () use ($request, $id, $data) {
            $case = HiringReviewCase::where('requester_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
            if ($case->status === 'open' || $case->appealed || $case->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['details' => 'This decision is no longer available for appeal.']);
            }
            $case->status = 'open';
            $case->appealed = true;
            $case->record('appeal', $data['details']);
        }, 3);

        return to_route('disputes.ratings.index')->with('notice', 'Your appeal was sent for independent review.');
    }

    public function queue(Request $request): Response
    {
        $filters = $request->validate(['status' => 'sometimes|in:open,resolved', 'company' => 'sometimes|integer|min:1']);
        $status = $filters['status'] ?? 'open';
        $cases = HiringReviewCase::reviewableBy($request->user())
            ->when(isset($filters['company']), fn ($q) => $q->where('employer_id', $filters['company']))
            ->when($status === 'open', fn ($q) => $q->where('status', 'open')
                ->orderByRaw("case when reason in ('retaliation','privacy') then 0 else 1 end")->oldest('updated_at'),
                fn ($q) => $q->where('status', '!=', 'open')->latest('updated_at'))
            ->orderBy('id')->paginate(10)->withQueryString();

        $cases->setCollection($cases->getCollection()->reject(fn ($case) => EmployerReputation::participated($case->employer_id, $request->user())));
        $profiles = EmployerReputation::current()->whereIn('employer_id', $cases->pluck('employer_id'))
            ->get(self::PROFILE_FIELDS)->keyBy('employer_id');

        return response()->view('hiring-review-cases', ['staff' => true, 'cases' => $cases, 'profiles' => $profiles,
            'status' => $status, 'filters' => $filters])->header('Cache-Control', 'private, no-store');
    }

    private function profile(int $company): ?EmployerReputation
    {
        return EmployerReputation::current()->where('employer_id', $company)
            ->lockForUpdate()->first(self::PROFILE_FIELDS);
    }

    public function resolve(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(HiringReviewCase::OUTCOMES))],
            'version' => 'required|integer', 'profile_version' => 'nullable|uuid',
            'decision' => 'required|string|min:15|max:800',
        ]);
        DB::transaction(function () use ($request, $data, $id) {
            $staff = $request->user();
            $case = HiringReviewCase::reviewableBy($staff)->lockForUpdate()->findOrFail($id);
            abort_if(EmployerReputation::participated($case->employer_id, $staff), 403);
            $profile = $this->profile($case->employer_id);
            $action = $data['action'];
            if ($case->status !== 'open' || $case->version !== (int) $data['version']
                || ! isset($case->outcomes($profile)[$action])
                || ($profile?->version !== ($data['profile_version'] ?? null))) {
                throw ValidationException::withMessages(['action' => 'This case or summary changed. Refresh and review the current status.']);
            }

            if ($action === 'restore' && HiringReviewCase::where('employer_id', $case->employer_id)
                ->whereKeyNot($case->id)->where('status', 'open')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['action' => 'Review the other open cases before lifting this hold.']);
            }

            $audit = AdminAuditEvent::begin($staff, $case, 'rating-case-'.$action);
            if ($action === 'remove') {
                $profile->published_response = null;
                $profile->saveDecision();
            } elseif (in_array($action, ['hold', 'restore'])) {
                $profile->on_hold = $action === 'hold';
                $profile->saveDecision();
            }

            $case->status = $action;
            $case->reviewer_id = $staff->id;
            $case->record($action, $data['decision']);
            $audit->finish('completed');
        }, 3);

        return to_route('admin.disputes.ratings.index')->with('notice', 'Decision recorded and shared with the requester.');
    }
}
