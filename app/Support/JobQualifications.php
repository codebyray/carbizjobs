<?php

namespace App\Support;

use App\Models\CandidateProfile;
use App\Models\JobListing;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class JobQualifications
{
    public const ANSWERS = ['yes' => 'Yes', 'no' => 'Not yet'];

    private const TYPES = [
        'ase_certifications' => 'ASE',
        'manufacturer_certifications' => 'Manufacturer certification',
        'skills' => 'Skill',
        'specialties' => 'Specialty',
        'equipment' => 'Equipment experience',
    ];

    // The position of each row is bound to the reviewed application version.
    public static function criteria(JobListing $job): array
    {
        $rows = [];
        if ($job->experience_years > 0) {
            $rows[] = ['type' => 'experience', 'value' => (string) $job->experience_years, 'required' => true];
        }
        foreach ([true, false] as $required) {
            foreach (self::TYPES as $type => $label) {
                $prefix = $required ? (str_ends_with($type, '_certifications') ? '' : 'required_') : 'preferred_';
                foreach ($job->{$prefix.$type} ?? [] as $value) {
                    $rows[] = compact('type', 'value', 'required');
                }
            }
        }

        return $rows;
    }

    public static function label(array $row): string
    {
        $value = $row['value'];

        return match ($row['type']) {
            'experience' => $value.'+ '.Str::plural('year', (int) $value).' of experience',
            'ase_certifications' => 'ASE '.Str::upper(AutomotiveDetails::key('ase_certifications', $value)),
            default => self::TYPES[$row['type']].' · '.$value,
        };
    }

    public static function responses(Request $request, JobListing $job): array
    {
        $rows = self::criteria($job);
        $answers = $request->validate([
            'qualifications' => $rows ? ['sometimes', 'array:'.implode(',', array_keys($rows))] : ['prohibited'],
            'qualifications.*' => ['array:answer,note'],
            'qualifications.*.answer' => ['nullable', 'string', Rule::in(array_keys(self::ANSWERS))],
            'qualifications.*.note' => ['nullable', 'string', 'max:300'],
        ], [
            'qualifications.*.answer.in' => 'Choose a listed response for each qualification.',
            'qualifications.*.note.max' => 'Keep each qualification example to 300 characters or fewer.',
        ])['qualifications'] ?? [];

        foreach ($rows as $index => $row) {
            $rows[$index] += [
                'answer' => $answers[$index]['answer'] ?? null,
                'note' => $answers[$index]['note'] ?? null,
            ];
        }

        return $rows;
    }

    private static function key(array $row): string
    {
        return (int) $row['required'].':'.$row['type'].':'.AutomotiveDetails::key($row['type'], $row['value']);
    }

    // Only supply live, already authorized badge labels and profile data. Never search
    // resumes, private matching preferences or document contents for inferred answers.
    public static function evidence(array $criteria, array $responses, iterable $reviewed = [], ?CandidateProfile $profile = null): array
    {
        $answers = collect($responses)->keyBy(self::key(...));
        $ase = [];
        foreach ($reviewed as $label) {
            $ase[AutomotiveDetails::key('ase_certifications', $label)] = true;
        }
        $tags = [];
        if ($profile) {
            foreach (['skills', 'specialties', 'credentials'] as $field) {
                foreach ($profile->tags($field) as $tag) {
                    $tags[$field][AutomotiveDetails::key($field, $tag)] = true;
                }
            }
        }

        $result = [];
        foreach ($criteria as $index => $row) {
            $response = $answers->get(self::key($row));
            $key = AutomotiveDetails::key($row['type'], $row['value']);
            $lines = [];
            if ($row['type'] === 'ase_certifications' && isset($ase[$key])) {
                $lines[] = 'Document reviewed · Shared ASE badge';
            } elseif (isset($tags[$row['type']][$key]) ||
                ($row['type'] === 'ase_certifications' && isset($tags['credentials']['ase '.$key])) ||
                ($row['type'] === 'manufacturer_certifications' && isset($tags['credentials'][$key]))) {
                $lines[] = 'Unconfirmed · Listed on shared profile';
            }
            if (isset($response['answer'])) {
                $lines[] = 'Self-reported · '.self::ANSWERS[$response['answer']];
            }
            if (filled($response['note'] ?? null)) {
                $lines[] = 'Candidate example · '.$response['note'];
            }
            $result[$index] = $lines ? implode("\n", $lines) : ($response ? 'Unknown · No answer' : 'Unknown · Not asked');
        }

        return $result;
    }

    public static function previous(array $criteria, array $responses): array
    {
        return collect($responses)->keyBy(self::key(...))->except(array_map(self::key(...), $criteria))->values()->all();
    }
}
