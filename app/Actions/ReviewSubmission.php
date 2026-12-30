<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\ModerationReview;
use App\Services\BoardNotices;
use App\Services\ReferralProgram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReviewSubmission
{
    // Include the company in a listing review so a changed identity requires a fresh preview.
    public static function version(Employer $company, ?JobListing $job = null): string
    {
        return hash('sha256', serialize([$company->getRawOriginal(), $job?->getRawOriginal()]));
    }

    public function handle(Request $request, Employer $company, ?JobListing $listing = null): void
    {
        $actions = $listing ? ['publish', 'reject', 'close'] : ['approve', 'reject', 'suspend', 'reinstate'];
        $data = $request->validate([
            'action' => ['required', 'string', Rule::in($actions)],
            'version' => ['required', 'string'],
            'notes' => ['required_if:action,reject,suspend,close', 'nullable', 'string', 'max:2000'],
        ], ['notes.required_if' => 'Tell the employer why you made this decision.']);

        DB::transaction(function () use ($request, $company, $listing, $data) {
            $profile = Employer::lockForUpdate()->findOrFail($company->id);
            abort_if($profile->user_id === $request->user()->id, 403);
            $job = $listing ? $profile->jobListings()->lockForUpdate()->findOrFail($listing->id) : null;
            if ($data['version'] !== self::version($profile, $job)) {
                throw ValidationException::withMessages(['version' => 'This submission changed. Check the current details before reviewing it again.']);
            }

            $subject = $job ?? $profile;
            $review = new ModerationReview;
            $review->employer_id = $profile->id;
            $review->job_listing_id = $job?->id;
            $review->reviewer_id = $request->user()->id;
            $review->previous_status = $subject->status->value;
            $review->notes = $data['notes'] ?? null;

            if ($job) {
                $job->status = $this->jobDecision($data['action'], $profile, $job);
                $job->reviewed_by = $review->reviewer_id;
                $job->reviewed_at = now();
                $job->review_notes = $review->notes;
            } else {
                $profile->status = match ([$profile->status, $data['action']]) {
                    [EmployerStatus::Pending, 'approve'], [EmployerStatus::Suspended, 'reinstate'] => EmployerStatus::Active,
                    [EmployerStatus::Pending, 'reject'] => EmployerStatus::Rejected,
                    [EmployerStatus::Active, 'suspend'] => EmployerStatus::Suspended,
                    default => $this->invalidTransition(),
                };
            }

            $subject->save();
            $review->status = $subject->status->value;
            $review->save();
            AdminAuditEvent::review($review);
            if ($job && $data['action'] === 'publish') {
                ReferralProgram::published($profile, $job);
            }
            BoardNotices::reviewed($profile, $job, $data['action']);
        }, 3);
    }

    private function jobDecision(string $action, Employer $company, JobListing $job): ListingStatus
    {
        if ($action === 'publish') {
            Gate::authorize('jobs.publish');
        }

        $status = match ([$job->effectiveStatus(), $action]) {
            [ListingStatus::Pending, 'publish'] => ListingStatus::Published,
            [ListingStatus::Pending, 'reject'] => ListingStatus::Rejected,
            [ListingStatus::Published, 'close'] => ListingStatus::Archived,
            default => $this->invalidTransition(),
        };

        if ($status === ListingStatus::Published) {
            if ($company->status !== EmployerStatus::Active) {
                throw ValidationException::withMessages(['company' => 'Approve the company before publishing a job.']);
            }

            $job->ensureReadyForReview();
            $job->published_at = now();
            $job->expires_at = $job->published_at->addDays(JobListing::termDays());
        }

        return $status;
    }

    private function invalidTransition(): never
    {
        throw ValidationException::withMessages(['action' => 'This action is unavailable for the current status.']);
    }
}
