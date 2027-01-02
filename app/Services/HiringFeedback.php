<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Models\ApplicationSubmission;
use App\Models\HiringMember;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class HiringFeedback
{
    public const RATINGS = [
        'overall' => ['Overall experience', 'How was your experience with this hiring process?'],
        'communication' => ['Communication', 'Were updates timely and next steps clear?'],
        'professionalism' => ['Professionalism', 'Did the hiring team treat you with respect?'],
        'accuracy' => ['Job description accuracy', 'How closely did the listing match what you learned about the role?'],
        'interview' => ['Interview experience', 'How well did the interviewers prepare and give you a chance to ask questions?'],
    ];

    public const SCALE = [1 => 'Very poor', 2 => 'Poor', 3 => 'Fair', 4 => 'Good', 5 => 'Excellent'];

    public const IMPROVEMENTS = [
        'updates' => 'More frequent updates', 'timing' => 'Faster decisions', 'schedule' => 'Easier scheduling',
        'pay' => 'Clearer pay and benefits', 'duties' => 'More detail about duties', 'respect' => 'More respectful communication',
    ];

    public static function prompt(User $candidate, ?int $listing): ?object
    {
        if (! $listing || ! $candidate->can(['candidate-portal', 'applications.own.view', 'applications.own.update'])) {
            return null;
        }

        return self::opportunities($candidate, $listing)->first();
    }

    public static function opportunities(User $candidate, ?int $listing = null): Builder
    {
        // Only employer decisions count. A candidate's tracker and private pipeline stages are not evidence.
        $applications = ApplicationSubmission::contactable()->where('user_id', $candidate->id)
            ->when($listing, fn ($q) => $q->where('job_listing_id', $listing));
        $decisions = (clone $applications)->where(fn ($q) => $q->where('hired_at', '<=', now())->orWhere('rejected_at', '<=', now()))
            ->selectRaw('job_listing_id, 0 as interviewed, coalesce(hired_at, rejected_at) as activity');

        // A rejection closes scheduling access. Verify completed rounds independently without
        // retrieving private notes, scorecards, attendance labels or conversation content.
        $meetings = Interview::completed()->where('status', 'confirmed')
            ->when($listing, fn ($q) => $q->where('job_listing_id', $listing))
            ->where(function ($sources) use ($applications, $candidate) {
                $sources->where(fn ($direct) => $direct->whereNull('contact_request_id')
                    ->whereIn('application_submission_id', $applications->whereColumn('application_submissions.job_listing_id', 'interviews.job_listing_id')
                        ->where('interview_reply', 'interested')->select('id')));
                if ($candidate->can('profile.own.view')) {
                    $sources->orWhere(fn ($outreach) => $outreach->whereNull('application_submission_id')
                        ->whereHas('contact', fn ($contact) => $contact->professionalConnection()
                            ->whereHas('profile', fn ($profile) => $profile->where('user_id', $candidate->id))
                            ->whereExists(fn ($jobs) => $jobs->from('job_listings')->selectRaw('1')
                                ->whereColumn('job_listings.id', 'interviews.job_listing_id')
                                ->whereColumn('job_listings.employer_id', 'contact_requests.employer_id'))));
                }
            })->selectRaw('job_listing_id, 1 as interviewed, active_until as activity');

        $hires = JobOffer::visibleTo($candidate)->where('candidate_id', $candidate->id)
            ->where('status', 'accepted')
            ->when($listing, fn ($q) => $q->where('job_listing_id', $listing))
            ->whereNull('superseded_at')->where('hired_at', '<=', now())
            ->selectRaw('job_listing_id, 0 as interviewed, hired_at as activity');

        $events = DB::query()->fromSub($decisions->unionAll($meetings)->unionAll($hires), 'events')
            ->selectRaw('job_listing_id, max(interviewed) as interviewed, max(activity) as activity')
            ->groupBy('job_listing_id');

        return JobListing::forHiring()->where('job_listings.is_confidential', false)
            ->joinSub($events, 'history', 'history.job_listing_id', '=', 'job_listings.id')
            ->join('employers as company', 'company.id', '=', 'job_listings.employer_id')
            ->whereNull('company.deleted_at')->where('company.status', EmployerStatus::Active)
            ->where('company.user_id', '!=', $candidate->id)
            ->whereNotIn('company.id', HiringMember::where('user_id', $candidate->id)->whereNotNull('accepted_at')->select('employer_id'))
            ->leftJoin('application_submissions as entry', fn ($join) => $join->on('entry.job_listing_id', '=', 'job_listings.id')
                ->where('entry.user_id', $candidate->id))
            ->whereNull('entry.withdrawn_at')
            ->where(fn ($q) => $q->whereNull('entry.id')->orWhere(fn ($q) => $q->whereColumn('entry.owner_id', 'company.user_id')
                ->whereColumn('entry.company_name', 'company.name')))
            ->leftJoin('hiring_feedback_receipts as receipt', fn ($join) => $join->on('receipt.job_listing_id', '=', 'job_listings.id')
                ->where('receipt.user_id', $candidate->id))
            ->selectRaw('job_listings.id, company.id as employer_id, company.name, coalesce(entry.job_title, job_listings.title) as title,
                history.interviewed, history.activity, receipt.user_id is not null as sent')
            ->toBase();
    }
}
