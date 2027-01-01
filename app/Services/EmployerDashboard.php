<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;

final class EmployerDashboard
{
    public function overview(User $viewer): array
    {
        $live = JobListing::whereIn('employer_id', $viewer->employers()->select('id'))->visible()->forHiring();
        $data = [
            'expiring' => (clone $live)->where('expires_at', '<=', now()->addWeek())->count(),
            'broken' => (clone $live)->where('link_health', 'broken')->count(),
        ];

        if (! $viewer->can('applications.own.view')) {
            return $data;
        }

        $data['newApplications'] = ApplicationSubmission::readableByEmployer($viewer)->whereNull('reviewed_at')->count();
        if ($viewer->can('use-offers')) {
            $data['pendingOffers'] = JobOffer::visibleTo($viewer)->where('owner_id', $viewer->id)->pending()->count();
        }
        if ($viewer->can('use-interviews')) {
            $data += $this->schedule($viewer);
        }

        return $data;
    }

    private function schedule(User $viewer): array
    {
        $scheduled = Interview::scheduled();
        $owned = (clone $scheduled)->ownedBy($viewer);
        $assigned = $scheduled->assignedTo($viewer);
        $scheduledCount = $owned->count() + $assigned->count();

        // An interviewer assignment grants the meeting brief only, never the application.
        $columns = ['id', 'job_listing_id', 'starts_at', 'timezone', 'format', 'duration', 'round_number', 'round_type'];
        $meetings = $owned->with(['submission:id,applicant,job_title,company_name',
            'contact:id,candidate_profile_id,employer_id', 'contact.profile:id,display_name',
            'contact.company:id,name', 'listing:id,title'])
            ->orderBy('starts_at')->orderBy('id')->limit(3)
            ->get([...$columns, 'application_submission_id', 'contact_request_id']);
        $assignments = $assigned->with('listing:id,title')->orderBy('starts_at')->orderBy('id')->limit(3)->get($columns);
        $assignedIds = $assignments->modelKeys();
        $meetings = $meetings->concat($assignments)->sortBy('starts_at')->take(3);

        return compact('meetings', 'assignedIds', 'scheduledCount');
    }
}
