<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\Finalist;
use App\Models\Interview;
use App\Models\InterviewScorecard;
use App\Models\PipelineActivity;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Support\JobQualifications;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class ApplicantComparison
{
    public function sections(User $viewer, Collection $items): array
    {
        $criteria = JobQualifications::criteria($items->first()['listing']);
        $people = $this->details($viewer, $items, $criteria);
        $sections = [];
        $row = function (string $section, string $label, callable $value, string $missing, array $links = []) use ($people, &$sections) {
            $cells = $people->map($value)->map(fn ($cell) => filled($cell) ? $cell : null);
            $different = $cells->map(fn ($cell) => $cell === null ? null : Str::squish($cell))->uniqueStrict()->count() > 1;
            $sections[$section][] = compact('label', 'cells', 'different', 'missing', 'links');
        };

        if ($people->contains(fn ($person) => $person['finalist'] !== null)) {
            $row('Finalist review', 'Internal status', fn ($p) => $p['finalist']
                ? Finalist::STATUSES[$p['finalist']->status].' · Round '.$p['finalist']->round : null, 'Not a finalist');
            $row('Finalist review', 'Current round recommendations', function ($p) {
                $item = $p['finalist'];
                if (! $item) {
                    return null;
                }
                $counts = $item->reviews->where('round', $item->round)
                    ->countBy(fn ($review) => $review->recommendation ?? 'pending');

                return collect(PipelineActivity::RECOMMENDATIONS + ['pending' => 'Outstanding'])
                    ->filter(fn ($label, $key) => $counts->has($key))
                    ->map(fn ($label, $key) => $label.' · '.$counts[$key])->join("\n");
            }, 'No evaluations');
        }

        foreach ($criteria as $index => $criterion) {
            $row($criterion['required'] ? 'Required qualifications' : 'Preferred qualifications',
                JobQualifications::label($criterion), fn ($p) => $p['qualifications'][$index], 'Unknown');
        }

        if ($people->contains(fn ($p) => $p['projects']->isNotEmpty())) {
            $row('Project portfolio', 'Work samples', fn ($p) => $p['projects']->pluck('title')->join("\n"), 'Not shared',
                $items->map(fn ($item) => $item['url'].'#portfolio')->all());
            foreach (['skills' => 'Project skills', 'tools' => 'Tools used'] as $field => $label) {
                $row('Project portfolio', $label, fn ($p) => $p['projects']->flatMap(fn ($project) => $project->details[$field] ?? [])
                    ->unique()->join(', '), 'Not listed');
            }
        }

        $row('Experience and skills', 'Application experience', fn ($p) => $p['snapshot']['experience'] ?? null, 'Not provided');
        $row('Experience and skills', 'Shared work history', function ($p) {
            return collect($p['profile']?->experience)->filter(fn ($job) => $job['visible'] ?? false)
                ->map(fn ($job) => collect([$job['title'], ($job['show_company'] ?? false) ? ($job['company'] ?? null) : null,
                    $job['period'] ?? null])->filter()->join(' · '))->join("\n");
        }, 'Not shared');
        foreach (['skills', 'specialties', 'credentials'] as $field) {
            $row($field === 'credentials' ? 'Certifications' : 'Experience and skills',
                $field === 'credentials' ? 'Profile credentials' : CandidateProfile::SECTIONS[$field],
                fn ($p) => collect($p['profile']?->tags($field))->sort(SORT_NATURAL | SORT_FLAG_CASE)->join(' · '), 'Not shared');
        }
        $row('Certifications', 'Current certifications', fn ($p) => $p['certificates']
            ->sort()->join("\n"), 'Not shared');

        // Questions can change between applications. Align by prompt, never by array position.
        $questions = [];
        foreach ($people as $person) {
            foreach ($person['answers'] as $key => $responses) {
                $questions[$key] ??= $responses->first()['question'];
            }
        }
        if (! $questions) {
            $row('Screening responses', 'Questions', fn () => null, 'No responses');
        }
        foreach ($questions as $key => $question) {
            $row('Screening responses', $question, fn ($p) => $p['answers']->get($key)
                ?->map(fn ($response) => $response['answer'] ?? 'Not answered')->join("\n"), 'Not asked');
        }

        $row('Interview scorecards', 'Submitted scorecards', fn ($p) => $p['feedback']->count() ?: null, 'None available');
        if ($people->contains(fn ($p) => $p['feedback']->isNotEmpty())) {
            foreach (InterviewScorecard::CRITERIA as $key => [$label]) {
                $row('Interview scorecards', $label, function ($p) use ($key) {
                    $scores = $p['feedback']->pluck('ratings.'.$key)->filter();

                    return $scores->isEmpty() ? null : number_format($scores->avg(), 1).' / 5 ('.$scores->count().')';
                }, 'Not assessed');
            }
            $row('Interview scorecards', 'Recommendations', fn ($p) => $p['feedback']->pluck('recommendation')
                ->filter()->map(fn ($key) => InterviewScorecard::RECOMMENDATIONS[$key])->sort()->join("\n"), 'None available');
            foreach (InterviewScorecard::NOTES as $key => $label) {
                $row('Interview scorecards', $label, fn ($p) => $p['feedback']
                    ->filter(fn ($feedback) => filled($feedback[$key] ?? null))
                    ->map(fn ($feedback) => $feedback['by']."\n".$feedback[$key])->join("\n\n"), 'None available');
            }
        }
        $row('Hiring team', 'Latest evaluation per reviewer', fn ($p) => $p['evaluations']->map(fn ($review) => ($review->actor?->name ?? 'Former teammate').' · '.PipelineActivity::RECOMMENDATIONS[$review->recommendation]."\n".$review->note
        )->join("\n\n"), 'None available');

        return $sections;
    }

    private function details(User $viewer, Collection $items, array $criteria): Collection
    {
        $listing = $items->first()['listing'];
        $owner = $listing->employer->user_id === $viewer->id;
        $candidates = $items->pluck('candidate');
        // Only the listing owner sees the team tally. Do not load feedback or decision reasons here.
        $finalists = $owner ? Finalist::visibleTo($viewer)->where('owner_id', $viewer->id)
            ->where('job_listing_id', $listing->id)->whereIn('candidate_id', $candidates)
            ->with(['reviews' => fn ($q) => $q->whereNull('cancelled_at')->select('finalist_id', 'round', 'recommendation')])
            ->get()->keyBy('candidate_id') : collect();
        $applications = $items->pluck('entry')->filter()->keyBy('user_id');
        // A sourced card can predate Quick Apply. Only the owner can join these independent records.
        if ($owner && $items->contains('entry', null)) {
            $applications = $applications->union(ApplicationSubmission::receivedBy($viewer)
                ->where('job_listing_id', $listing->id)->whereIn('user_id', $candidates)->get()->keyBy('user_id'));
        }
        (new \Illuminate\Database\Eloquent\Collection($applications->all()))
            ->load(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)->latest('portfolio_projects.id')]);
        $cards = PipelineEntry::forTeam($viewer)->where('job_listing_id', $listing->id)
            ->where('user_id', $listing->employer->user_id)
            ->where(fn ($q) => $q->whereIn('application_submission_id', $applications->pluck('id'))
                ->orWhere(fn ($sourced) => $sourced->whereNull('application_submission_id')
                    ->whereHas('profile', fn ($p) => $p->whereIn('user_id', $candidates))))
            ->with('profile:id,user_id')->get();

        $approved = CandidateProfile::approvedEmployer($viewer);
        $profiles = CandidateProfile::readableBy($viewer)->whereIn('user_id', $candidates)
            ->where(fn ($q) => $q->where('discoverable', true)->orWhereIn('id', $cards->pluck('profile.id')->filter()))
            ->with([
                'certifications' => fn ($q) => $q->forDisplay($approved),
                // Only a comparison made from a sourced profile includes its wider portfolio.
                'portfolioProjects' => fn ($projects) => $projects->sharedWith($approved)
                    ->whereIn('portfolio_projects.user_id', $items->whereNull('entry')->pluck('candidate'))->latest('id'),
            ])->get()->keyBy('user_id');
        $badges = CandidateCertification::forApplicants($viewer, $applications->keys()->diff($profiles->keys()));
        $evaluations = PipelineActivity::readableBy($viewer)->whereIn('id', PipelineActivity::readableBy($viewer)
            ->whereIn('pipeline_entry_id', $cards->pluck('id'))->whereNotNull('recommendation')
            ->selectRaw('MAX(id)')->groupBy('pipeline_entry_id', 'actor_id'))
            ->with('actor:id,name')->latest('id')->get()->groupBy('pipeline_entry_id');

        $meetings = $viewer->can('use-interviews') ? Interview::reviewableBy($viewer)
            ->where('job_listing_id', $listing->id)
            ->where(fn ($q) => $q->whereIn('application_submission_id', $applications->pluck('id'))
                ->orWhere(fn ($q) => $q->whereNull('application_submission_id')->whereIn('pipeline_entry_id', $cards->pluck('id'))))
            ->with(['contact:id,candidate_profile_id', 'scorecards' => fn ($q) => $q->whereNotNull('submitted_at')->with('reviewer:id,name')
                ->when(! $owner, fn ($q) => $q->where('reviewer_id', $viewer->id))->latest('submitted_at')])
            ->latest('starts_at')->get() : collect();

        return $items->map(function ($item) use ($applications, $profiles, $cards, $badges, $evaluations, $meetings, $criteria, $finalists) {
            $id = $item['candidate'];
            $entry = $applications->get($id);
            $profile = $profiles->get($id);
            $snapshot = $entry?->applicant ?? [];
            $related = $cards->filter(fn ($card) => $card->application_submission_id
                ? $card->application_submission_id === $entry?->id : $card->profile?->user_id === $id);
            $feedback = $meetings->filter(fn ($meeting) => $meeting->application_submission_id
                ? $meeting->application_submission_id === $entry?->id
                : $profile && $meeting->contact?->candidate_profile_id === $profile->id
                    && $related->contains('id', $meeting->pipeline_entry_id))
                ->flatMap(fn ($meeting) => $meeting->scorecards->map(fn ($score) => [
                    'by' => ($score->reviewer?->name ?? 'Former reviewer').' · '.$meeting->roundLabel(),
                ] + $score->feedback));

            return [
                'finalist' => $finalists->get($id),
                'qualifications' => JobQualifications::evidence($criteria, $snapshot['qualifications'] ?? [],
                    ($profile ? $profile->certifications->where('document_reviewed', true) : $badges->get($id, collect()))->pluck('shared_label'),
                    $profile),
                'projects' => collect($entry?->portfolioProjects ?? [])->concat($profile?->portfolioProjects ?? [])->unique('id'),
                'profile' => $profile, 'snapshot' => $snapshot, 'feedback' => $feedback,
                'answers' => collect($snapshot['responses'] ?? [])->groupBy(fn ($r) => Str::lower(Str::squish($r['question']))),
                'certificates' => $profile
                    ? $profile->certifications->map(fn ($cert) => $cert->shared_label.($cert->document_reviewed ? ' · Document reviewed' : ' · Self-reported'))
                    : $badges->get($id, collect())->map(fn ($badge) => $badge->shared_label.' · Document reviewed'),
                'evaluations' => $related->flatMap(fn ($card) => $evaluations->get($card->id, [])),
            ];
        });
    }
}
