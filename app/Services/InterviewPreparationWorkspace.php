<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\Interview;
use App\Models\JobListing;
use App\Support\AutomotiveDetails;
use App\Support\JobQualifications;
use App\Support\WorkplaceProfile;

final class InterviewPreparationWorkspace
{
    public function visibleJob(Interview $meeting): ?JobListing
    {
        $job = JobListing::visible()->with('employer')->find($meeting->job_listing_id);
        // A confidential receipt must stay confidential if a listing is republished.
        if ($job && ($job->employer->user_id !== $meeting->ownerId()
            || $job->publicCompanyName() !== $meeting->companyName())) {
            return null;
        }

        return $job;
    }

    public function forInterview(Interview $meeting): array
    {
        $job = $this->visibleJob($meeting);
        $company = $job && ! $job->is_confidential
            ? Employer::publicCareers()->find($job->employer_id) : null;
        $workplaces = [];
        $faqs = collect();
        $sites = [];
        if ($company) {
            $sites = EmployerFaq::sites($company);
            $relevant = ['company'];
            if ($job->city) {
                $place = $job->city.', '.$job->state_code;
                $workplaces = array_filter(WorkplaceProfile::profiles($company),
                    fn ($site) => strcasecmp($site['place'], $place) === 0);
                if (strcasecmp($company->city.', '.$company->state_code, $place) === 0) {
                    $relevant[] = 'main';
                }
                foreach ($company->career_locations ?? [] as $site) {
                    if (isset($site['id']) && strcasecmp($site['city'].', '.$site['state'], $place) === 0) {
                        $relevant[] = $site['id'];
                    }
                }
            }
            $faqs = EmployerFaq::publishedFor($company)->whereIn('site', $relevant)
                ->latest('published_at')->latest('id')->get();
        }

        $responses = $meeting->submission?->applicant['qualifications'] ?? [];
        $facts = $job ? AutomotiveDetails::facts($job) : [];
        $checklist = $this->checklist($meeting, $job);

        return compact('meeting', 'job', 'company', 'workplaces', 'sites', 'faqs', 'facts', 'responses', 'checklist');
    }

    public function checklist(Interview $meeting, ?JobListing $job): array
    {
        $responses = $meeting->submission?->applicant['qualifications'] ?? [];
        $tasks = [
            'role' => 'Review the responsibilities for '.$meeting->position().' and pick two strengths to discuss.',
            'employer' => $job && ! $job->is_confidential
                ? 'Prepare a question about how the team at '.$meeting->companyName().' measures success.'
                : 'Prepare a question about the team and how they measure success.',
            'round' => match ($meeting->round_type) {
                'skills' => 'Walk through a technical problem, the checks you performed and how you verified the result.',
                'team' => 'Recall a time you worked with another department to solve a customer problem.',
                'screen' => 'Practice a short introduction and confirm your availability and start date.',
                'final' => 'Outline what you would aim to achieve in your first 90 days.',
                default => 'Choose a recent accomplishment and describe your contribution and the result.',
            },
        ];
        if ($meeting->round_number > 1) {
            $tasks['previous'] = 'Review what you discussed in the previous round and any open questions.';
        }

        $criteria = collect($responses ?: ($job ? JobQualifications::criteria($job) : []));
        $focus = $criteria->firstWhere('required', true) ?? $criteria->first();
        if ($focus) {
            $prompt = ($focus['answer'] ?? null) === 'no'
                ? 'Explain how you plan to build this qualification' : 'Choose an example that demonstrates this qualification';
            $tasks['qualification'] = $prompt.' — '.JobQualifications::label($focus).'.';
        }
        $tasks['logistics'] = match ($meeting->format) {
            'video' => 'Check the meeting link and test your camera, microphone and connection.',
            'phone' => 'Confirm who will call, charge your phone and choose a quiet spot.',
            'onsite' => 'Plan your route, parking and arrival time. Check any safety gear requirements.',
        };

        return $tasks;
    }
}
