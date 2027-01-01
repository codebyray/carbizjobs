<?php

namespace App\Support;

use App\Models\JobListing;
use App\Models\JobTemplate;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AutomotiveDetails
{
    public const QUALIFICATIONS = ['ase_certifications', 'manufacturer_certifications', 'vehicle_brands', 'specialties'];

    public const LISTS = [...self::QUALIFICATIONS, 'preferred_ase_certifications', 'preferred_manufacturer_certifications'];

    // Shop descriptions and private matching preferences have a narrower vocabulary.
    public const JOB_LISTS = [
        ...self::LISTS, 'required_skills', 'preferred_skills', 'required_specialties',
        'preferred_specialties', 'required_equipment', 'preferred_equipment',
    ];

    public const AMOUNTS = ['tool_allowance', 'uniform_allowance', 'sign_on_bonus'];

    public const PROGRAMS = ['apprenticeship' => 'Apprenticeship', 'trainee' => 'Trainee'];

    public const FLAGS = ['paid_training', 'certification_reimbursement', 'relocation_assistance', 'mentorship'];

    public const FIELDS = [
        ...self::JOB_LISTS, 'experience_years', 'guaranteed_hours', 'work_schedule', 'weekends',
        ...self::AMOUNTS, ...self::FLAGS, 'program_type', 'program_months', 'advancement_path',
    ];

    public const SCHEDULES = [
        'day' => 'Day shift', 'evening' => 'Evening shift', 'night' => 'Night shift',
        'rotating' => 'Rotating shifts', 'flexible' => 'Flexible hours', 'four_tens' => 'Four 10-hour days',
    ];

    public const WEEKENDS = [
        'none' => 'No weekends', 'occasional' => 'Occasional weekends', 'rotating' => 'Rotating weekends',
        'saturday' => 'Saturdays required', 'sunday' => 'Sundays required', 'required' => 'Weekends required',
    ];

    public static function casts(): array
    {
        return [
            ...array_fill_keys(self::JOB_LISTS, 'array'),
            ...array_fill_keys(self::FLAGS, 'boolean'),
            ...array_fill_keys([...self::AMOUNTS, 'experience_years', 'guaranteed_hours', 'program_months'], 'integer'),
        ];
    }

    // The editor uses commas. CSV and XML use pipes, and JSON can supply arrays.
    public static function input(array $row, string $separator = ','): array
    {
        $fields = Arr::only($row, self::FIELDS);
        foreach ($fields as $key => $value) {
            if ($value === null || $value === '') {
                $fields[$key] = null;
            } elseif (in_array($key, self::JOB_LISTS, true)) {
                $items = is_string($value) ? explode($separator, $value, 21) : $value;
                if (is_array($items) && count($items) <= 20) {
                    $items = array_map(fn ($item) => is_string($item) ? trim($item) : $item, $items);
                }
                $fields[$key] = $items === [] ? null : $items;
            } elseif (in_array($key, self::FLAGS, true)) {
                $fields[$key] = match (is_string($value) ? strtolower($value) : $value) {
                    true, 1, '1', 'yes', 'true' => true,
                    false, 0, '0', 'no', 'false' => false,
                    default => $value,
                };
            } elseif ($key !== 'advancement_path' && ! is_string($value) && ! is_int($value)) {
                // Laravel's integer rule alone also accepts JSON true.
                $fields[$key] = 'invalid';
            }
        }

        // Disabled program inputs are omitted when switching back to a standard job.
        if (array_key_exists('program_type', $fields) && $fields['program_type'] === null) {
            $fields += ['program_months' => null, 'advancement_path' => null];
        }

        return $fields;
    }

    public static function key(string $field, string $value): string
    {
        $value = Str::lower(Str::squish($value));

        return str_ends_with($field, 'ase_certifications') ? preg_replace('/^ase +/', '', $value) : $value;
    }

    public static function rules(): array
    {
        $list = ['bail', 'nullable', 'array', 'list', 'max:20', function (string $field, array $items, Closure $fail, $validator) {
            $seen = [];
            foreach ($items as $item) {
                if (! is_string($item) || blank($item) || mb_strlen($item) > 80 || preg_match('/[<>,|\p{C}]/u', $item)) {
                    $fail('Use plain text up to 80 characters per item for :attribute. Remove empty entries.');

                    return;
                }
                $key = self::key($field, $item);
                if (isset($seen[$key])) {
                    $fail('Remove duplicate entries from :attribute.');

                    return;
                }
                $seen[$key] = true;
            }
            if (str_starts_with($field, 'preferred_')) {
                $base = Str::after($field, 'preferred_');
                $required = str_ends_with($base, '_certifications') ? $base : 'required_'.$base;
                foreach ((array) ($validator->getData()[$required] ?? []) as $item) {
                    if (is_string($item) && isset($seen[self::key($field, $item)])) {
                        $fail(str_ends_with($base, '_certifications')
                            ? 'List each certification as either required or preferred.'
                            : 'List each qualification as either required or preferred.');

                        return;
                    }
                }
            }
        }];

        return [
            ...array_fill_keys(self::JOB_LISTS, $list),
            'program_type' => ['nullable', 'required_with:program_months,advancement_path', 'string', Rule::in(array_keys(self::PROGRAMS))],
            'program_months' => ['nullable', 'integer', 'between:1,120'],
            'advancement_path' => ['nullable', 'string', 'max:255', 'not_regex:/[<>\p{C}]/u'],
            'experience_years' => ['nullable', 'integer', 'between:0,60'],
            'guaranteed_hours' => ['nullable', 'integer', 'between:1,168'],
            'work_schedule' => ['nullable', 'string', Rule::in(array_keys(self::SCHEDULES))],
            'weekends' => ['nullable', 'string', Rule::in(array_keys(self::WEEKENDS))],
            ...array_fill_keys(self::AMOUNTS, ['nullable', 'integer', 'between:1,9999999']),
            ...array_fill_keys(self::FLAGS, ['nullable', 'boolean']),
        ];
    }

    public static function facts(JobListing|JobTemplate $job): array
    {
        $years = $job->experience_years;
        $facts = [
            'Training program' => self::PROGRAMS[$job->program_type] ?? null,
            'Program length' => $job->program_months ? $job->program_months.' '.Str::plural('month', $job->program_months) : null,
            'Advancement' => $job->advancement_path,
            'Experience' => match ($years) {
                null => null,
                0 => 'No experience required',
                1 => 'At least 1 year',
                default => "At least $years years",
            },
            'Required ASE certifications' => implode(', ', $job->ase_certifications ?? []),
            'Required manufacturer certifications' => implode(', ', $job->manufacturer_certifications ?? []),
            'Required skills' => implode(', ', $job->required_skills ?? []),
            'Required specialties' => implode(', ', $job->required_specialties ?? []),
            'Required equipment experience' => implode(', ', $job->required_equipment ?? []),
            'Preferred skills' => implode(', ', $job->preferred_skills ?? []),
            'Preferred specialties' => implode(', ', $job->preferred_specialties ?? []),
            'Preferred equipment experience' => implode(', ', $job->preferred_equipment ?? []),
            'Preferred ASE certifications' => implode(', ', $job->preferred_ase_certifications ?? []),
            'Preferred manufacturer certifications' => implode(', ', $job->preferred_manufacturer_certifications ?? []),
            'Vehicle brands' => implode(', ', $job->vehicle_brands ?? []),
            'Specialties' => implode(', ', $job->specialties ?? []),
            'Schedule' => self::SCHEDULES[$job->work_schedule] ?? null,
            'Weekends' => self::WEEKENDS[$job->weekends] ?? null,
            'Guaranteed hours' => $job->guaranteed_hours ? $job->guaranteed_hours.' per week' : null,
        ];
        if ($job->pay_basis && ($job instanceof JobTemplate || ($job->pay_min_cents === null && $job->pay_max_cents === null))) {
            $facts['Pay basis'] = ucfirst(str_replace('_', ' ', $job->pay_basis->value));
        }
        foreach (self::AMOUNTS as $field) {
            if ($job->$field) {
                $label = $field === 'sign_on_bonus' ? 'Sign-on bonus' : ucfirst(str_replace('_', ' ', $field));
                $facts[$label] = '$'.number_format($job->$field).($field === 'sign_on_bonus' ? '' : ' per year');
            }
        }
        foreach (self::FLAGS as $field) {
            if ($job->$field !== null) {
                $facts[ucfirst(str_replace('_', ' ', $field))] = $job->$field ? 'Yes' : 'No';
            }
        }

        return array_filter($facts, 'filled');
    }
}
