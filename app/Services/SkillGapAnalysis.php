<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\JobListing;
use App\Models\User;
use App\Support\AutomotiveDetails;
use App\Support\JobLocation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SkillGapAnalysis
{
    public const LIMIT = 50;

    public function analyze(User $candidate, array $role, bool $anywhere): array
    {
        $preferences = $candidate->recommendation_preferences ?? [];
        $answers = AutomotiveMatch::forCandidate($candidate);
        $years = isset($answers['experience_years']) ? (int) $answers['experience_years'] : null;
        $known = $this->qualifications($candidate, $answers);

        $area = new JobLocation($anywhere ? '' : ($preferences['location'] ?? ''), (string) ($preferences['radius'] ?? JobLocation::DEFAULT_MILES));
        $workplace = $anywhere ? null : ($preferences['workplace'] ?? null);
        $jobs = $this->listings($candidate, $role['category']->id, $area, $workplace);

        $items = $openings = $scenarios = $experience = [];
        foreach (['specialties' => $role['skills'], 'ase_certifications' => $role['ase'] ?? []] as $field => $values) {
            foreach ($values as $value) {
                $key = self::key($field, $value);
                $items[$key] = self::item($field, $value, isset($known[$key]));
            }
        }

        $counts = ['match' => 0, 'review' => 0, 'unknown' => 0];
        foreach ($jobs as $job) {
            $met = $missing = $extras = $credentials = [];
            $minimum = $job->experience_years;
            $needsYears = $minimum > 0 && ($years === null || $years < $minimum);
            if ($needsYears) {
                $experience[$minimum] = $minimum;
                $missing[] = self::years($minimum);
            } elseif ($minimum !== null) {
                $met[] = $minimum === 0 ? 'No experience required' : self::years($minimum);
            }

            foreach (AutomotiveDetails::JOB_LISTS as $field) {
                $required = str_starts_with($field, 'required_') || in_array($field, ['ase_certifications', 'manufacturer_certifications'], true);
                $base = str_replace(['preferred_', 'required_'], '', $field);
                $seen = [];
                foreach ($job->$field ?? [] as $value) {
                    $key = self::key($base, $value);
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $items[$key] ??= self::item($base, $value, isset($known[$key]));
                    $items[$key][$required ? 'required' : 'mentions']++;
                    $label = $items[$key]['label'];
                    if (! $required) {
                        $extras[] = (str_starts_with($field, 'preferred_') ? 'Preferred ' : '').$label.($items[$key]['known'] ? ' ✓' : '');
                    } elseif ($items[$key]['known']) {
                        $met[] = $label;
                    } else {
                        $missing[] = $label;
                        $credentials[] = $key;
                    }
                }
            }

            $status = $missing ? 'review' : ($met ? 'match' : 'unknown');
            $counts[$status]++;
            if ($missing) {
                $scenarios[$job->id] = ['credentials' => $credentials, 'years' => $needsYears ? $minimum : 0];
            }
            $openings[] = compact('job', 'status', 'met', 'missing', 'extras');
        }

        // A required item mentioned by several openings takes priority over editorial ideas.
        uasort($items, fn ($a, $b) => [$b['required'], $b['mentions']] <=> [$a['required'], $a['mentions']]);
        $required = array_filter($items, fn ($item) => $item['required'] && ! $item['known']);
        $ideas = array_filter($items, fn ($item) => ! $item['known'] && ! $item['required']);
        $strengths = array_filter($items, fn ($item) => $item['known']);
        sort($experience);
        usort($openings, fn ($a, $b) => [$a['status'] === 'unknown', count($a['missing'])] <=> [$b['status'] === 'unknown', count($b['missing'])]);

        return compact('years', 'area', 'workplace', 'openings', 'counts', 'strengths', 'ideas', 'required', 'scenarios', 'experience');
    }

    private function qualifications(User $candidate, array $answers): array
    {
        $known = [];
        foreach (AutomotiveDetails::QUALIFICATIONS as $field) {
            foreach ($answers[$field] ?? [] as $value) {
                $known[self::key($field, $value)] = true;
            }
        }
        // Compare whole tags only. Never infer a credential or years from free text.
        if ($candidate->can('profile.own.view')) {
            $profile = CandidateProfile::where('user_id', $candidate->id)->first(['skills', 'specialties']);
            foreach ([$profile?->skills, $profile?->specialties] as $text) {
                foreach (explode(',', $text ?? '') as $skill) {
                    $known[self::key('specialties', $skill)] = true;
                    $known[self::key('skills', $skill)] = true;
                    $known[self::key('equipment', $skill)] = true;
                }
            }
        }

        return $known;
    }

    private function listings(User $candidate, int $categoryId, JobLocation $area, ?string $workplace): Collection
    {
        $query = JobListing::visible()->forHiring()->where('job_category_id', $categoryId)
            ->whereHas('employmentType', fn ($query) => $query->where('is_active', true))
            ->when($workplace, fn ($query) => $query->where('workplace', $workplace));
        foreach (['job_applications', 'dismissed_jobs'] as $table) {
            $query->whereNotIn('job_listings.id', DB::table($table)->select('job_listing_id')
                ->where('user_id', $candidate->id)->whereNotNull('job_listing_id'));
        }
        $area->apply($query);

        return $query->with('employer:id,name')->latest('published_at')->latest('job_listings.id')
            ->limit(self::LIMIT)->get(['job_listings.id', 'title', 'city', 'state_code', 'workplace', 'eligible_states',
                'employer_id', 'is_confidential', 'experience_years', ...AutomotiveDetails::JOB_LISTS]);
    }

    private static function key(string $field, string $value): string
    {
        return $field.':'.AutomotiveDetails::key($field, $value);
    }

    private static function item(string $field, string $value, bool $known): array
    {
        $label = match ($field) {
            'ase_certifications' => 'ASE '.Str::upper(AutomotiveDetails::key($field, $value)),
            'manufacturer_certifications' => 'Manufacturer · '.$value,
            'vehicle_brands' => 'Brand · '.$value,
            'equipment' => 'Equipment · '.$value,
            default => $value,
        };

        return compact('label', 'known') + ['required' => 0, 'mentions' => 0];
    }

    private static function years(int $years): string
    {
        return $years.'+ '.Str::plural('year', $years).' of experience';
    }
}
