<?php

namespace App\Services;

use App\Actions\SearchCandidates;
use App\Enums\Workplace;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Support\AutomotiveDetails;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

final class CandidateRecommendations
{
    public const LIMIT = 24;

    public function __construct(private SearchCandidates $search, private EarlyCareerMatch $earlyCareer) {}

    public function forListing(User $owner, JobListing $job, array $filters = []): Collection
    {
        $profiles = $this->search->results($owner, ['contactable' => true] + $filters)
            ->addSelect('experience')->reorder()
            ->whereDoesntHave('jobInvitations', fn ($invitations) => $invitations->where('job_listing_id', $job->id))
            ->whereNotIn('user_id', ApplicationSubmission::where('job_listing_id', $job->id)->whereNotNull('user_id')->select('user_id'))
            ->whereNotIn('id', PipelineEntry::where('job_listing_id', $job->id)
                ->where('user_id', $owner->id)->whereNotNull('candidate_profile_id')->select('candidate_profile_id'));
        if ($job->workplace === Workplace::Remote && $job->eligible_states) {
            $profiles->whereIn('state_code', $job->eligible_states);
        }

        // Keep only the best matches in memory. Never persist a directory snapshot.
        $top = new Collection;
        foreach ($profiles->lazyById(150) as $profile) {
            [$score, $reasons] = $this->rank($job, $profile);
            if (! $score) {
                continue;
            }
            unset($profile->experience);
            $profile->match_score = $score;
            $profile->match_reasons = $reasons;
            $top->push($profile);
            if ($top->count() > self::LIMIT * 2) {
                $top = $top->sortByDesc('match_score')->take(self::LIMIT);
            }
        }

        return $top->sortByDesc('match_score')->take(self::LIMIT)->values();
    }

    private function rank(JobListing $job, CandidateProfile $profile): array
    {
        $signals = $this->earlyCareer->forEmployer($job, $profile);
        $title = $this->terms($job->title);
        $experience = collect($profile->experience)->where('visible', true)->pluck('title')->implode(' ');
        foreach ([
            'Experience' => [$experience, 18],
            'Desired role' => [$profile->target_roles, 16],
            'Headline' => [$profile->headline, 12],
            'Skills' => [$profile->skills.' '.$profile->specialties, 10],
            'Training program' => [$profile->training_program, 10],
            'Practical skills' => [$profile->practical_skills, 10],
        ] as $label => [$text, $weight]) {
            $common = array_intersect($title, $this->terms($text));
            if ($common) {
                $signals[$label.' · '.implode(', ', $common)] = (int) ceil($weight * count($common) / count($title));
            }
        }

        $credentials = [...$profile->tags('credentials'), ...$profile->certifications->pluck('shared_label')];
        foreach (AutomotiveDetails::LISTS as $field) {
            if (! $job->$field) {
                continue;
            }
            $cert = str_ends_with($field, 'certifications');
            $shared = $cert ? $credentials : [...$profile->tags('specialties'), ...$profile->tags('skills')];
            $keys = array_map(fn ($item) => AutomotiveDetails::key($field, $item), $shared);
            $matches = array_filter($job->$field, fn ($item) => in_array(AutomotiveDetails::key($field, $item), $keys, true));
            if ($matches) {
                $label = $cert ? (str_starts_with($field, 'preferred') ? 'Preferred credential' : 'Listed credential')
                    : ($field === 'specialties' ? 'Specialty' : 'Vehicle brand');
                $signals[$label.' · '.implode(', ', $matches)] = min(3, count($matches)) * ($cert && ! str_starts_with($field, 'preferred') ? 16 : 10);
            }
        }

        // Logistics alone cannot qualify someone. Hidden history and personal search preferences never count.
        if (! $signals) {
            return [0, []];
        }
        if ($profile->career_stage && $this->earlyCareer->scheduleMatches($job, $profile)) {
            $signals['Preferred schedule'] = 4;
        }
        if ($job->workplace !== Workplace::Remote && $job->state_code === $profile->state_code) {
            if ($job->city && Str::lower($job->city) === Str::lower((string) $profile->city)) {
                $signals['Same city'] = 10;
            } else {
                $signals['Same state'] = 4;
            }
        }
        if (in_array($profile->workplace, [$job->workplace->value, 'flexible'], true)) {
            $signals['Workplace matches'] = 4;
        }
        if (in_array($profile->availability, ['available', 'open'], true)) {
            $signals[CandidateProfile::AVAILABILITY[$profile->availability]] = $profile->availability === 'available' ? 5 : 2;
        }

        return [array_sum($signals), array_keys($signals)];
    }

    private function terms(?string $text): array
    {
        $tokens = preg_split('/[^\pL\pN]+/u', Str::lower((string) $text), flags: PREG_SPLIT_NO_EMPTY);
        $words = array_map(fn ($term) => $term === 'tech' ? 'technician' : $term, $tokens);

        return array_diff(array_unique($words), ['a', 'an', 'the', 'and', 'or', 'in', 'at', 'of', 'for', 'to', 'with',
            'auto', 'automotive', 'car', 'job', 'full', 'part', 'time', 'hiring', 'needed', 'senior', 'junior', 'sr', 'jr']);
    }
}
