<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Interview;
use App\Models\JobOffer;
use App\Models\User;

final class CandidateDashboard
{
    public function __construct(private readonly CandidateActions $actions) {}

    public function activity(User $candidate): array
    {
        abort_unless($candidate->can('candidate-portal'), 403);
        $data = [];
        if ($candidate->can('jobs.saved.view')) {
            $data['savedCount'] = $candidate->savedJobs()->count();
        }
        if (! $candidate->can('applications.own.view')) {
            return $data;
        }

        $actions = $this->actions->queue($candidate, preview: true);
        $data['actionCenter'] = $actions;
        $data['sentCount'] = $candidate->submissions()->count();
        $data['recentSubmissions'] = $data['sentCount']
            ? ApplicationSubmission::candidateHistory($candidate)->limit(3)->get()
            : collect();

        if ($candidate->can('use-offers')) {
            $data['pendingOffers'] = $candidate->can('applications.own.update')
                ? $actions['counts']->get('offer', 0)
                : JobOffer::visibleTo($candidate)->where('candidate_id', $candidate->id)->pending()->whereNull('hired_at')->count();
        }

        if ($candidate->can('use-interviews')) {
            $scheduled = Interview::visibleTo($candidate)->forCandidate($candidate->id)->scheduled();
            $data['scheduledCount'] = $scheduled->count();
            $data['meetings'] = $data['scheduledCount']
                ? $scheduled->with(['submission:id,job_title,company_name', 'listing:id,title',
                    'contact:id,employer_id', 'contact.company:id,name'])
                    ->orderBy('starts_at')->orderBy('id')->limit(3)
                    ->get(['id', 'application_submission_id', 'contact_request_id', 'job_listing_id',
                        'starts_at', 'timezone', 'format', 'duration'])
                : collect();
        }

        return $data;
    }
}
