<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\JobListing;
use App\Support\EarlyCareer;
use App\Support\JobReferenceData;

final readonly class EarlyCareerMatch
{
    private array $types;

    public function __construct()
    {
        $this->types = array_column(JobReferenceData::filters()['types'], 'id', 'slug');
    }

    // The same structured evidence drives both sides of a match. A title alone is not an apprenticeship.
    private function opportunities(): array
    {
        return [
            'apprenticeship' => ['program_type', ['apprenticeship']],
            'trainee' => ['program_type', ['trainee']],
            'internship' => ['employment_type_id', array_filter([$this->types['internship'] ?? null])],
            'entry_level' => ['experience_years', [0]],
        ];
    }

    private function schedules(): array
    {
        return [
            'full_time' => ['employment_type_id', array_filter([$this->types['full-time'] ?? null])],
            'part_time' => ['employment_type_id', array_filter([$this->types['part-time'] ?? null])],
            'evenings' => ['work_schedule', ['evening']],
            'weekends' => ['weekends', ['saturday', 'sunday', 'required', 'rotating', 'occasional']],
        ];
    }

    public function forEmployer(JobListing $job, CandidateProfile $profile): array
    {
        $signals = [];
        if (! $profile->career_stage) {
            return [];
        }
        foreach ($this->opportunities() as $key => [$field, $values]) {
            if (in_array($key, $profile->opportunity_types ?? [], true) && in_array($job->$field, $values, true)) {
                $signals['Seeking · '.EarlyCareer::OPPORTUNITIES[$key]] = 16;
            }
        }
        $skills = array_map('mb_strtolower', $profile->tags('practical_skills'));
        foreach (['required_skills', 'preferred_skills', 'required_specialties', 'preferred_specialties', 'specialties'] as $field) {
            foreach ($job->$field ?? [] as $skill) {
                if (in_array(mb_strtolower($skill), $skills, true)) {
                    $signals['Practical skill · '.$skill] = 8;
                    break 2;
                }
            }
        }

        return $signals;
    }

    public function scheduleMatches(JobListing $job, CandidateProfile $profile): bool
    {
        foreach ($this->schedules() as $key => [$field, $values]) {
            if (in_array($key, $profile->schedule_preferences ?? [], true) && in_array($job->$field, $values, true)) {
                return true;
            }
        }

        return false;
    }

    public function forCandidate(CandidateProfile $profile, callable $signal): void
    {
        $choices = $profile->opportunity_types ?: array_keys(EarlyCareer::OPPORTUNITIES);
        [$condition, $bindings] = $this->condition($this->opportunities(), $choices);
        if (! $condition) {
            return;
        }
        $signal($profile->opportunity_types ? 'Matches your early career goals' : 'Early career opportunity', 10, $condition, $bindings);
        [$schedule, $times] = $this->condition($this->schedules(), $profile->schedule_preferences ?? []);
        if ($schedule) {
            $signal('Preferred schedule', 3, "$condition AND $schedule", [...$bindings, ...$times]);
        }
        $signal('Includes mentorship or paid training', 2, "$condition AND (mentorship = 1 OR paid_training = 1)", $bindings);
    }

    private function condition(array $rules, array $selected): array
    {
        $conditions = $bindings = [];
        foreach ($rules as $key => [$field, $values]) {
            if ($values && in_array($key, $selected, true)) {
                $conditions[] = $field.' IN ('.implode(',', array_fill(0, count($values), '?')).')';
                array_push($bindings, ...$values);
            }
        }

        return [$conditions ? '('.implode(' OR ', $conditions).')' : '', $bindings];
    }
}
