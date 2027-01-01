<?php

namespace App\Support;

use App\Models\CandidateProfile;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class EarlyCareer
{
    public const STAGES = [
        'student' => 'Student', 'recent_graduate' => 'Recent graduate',
        'entry_level' => 'Entry-level candidate', 'career_changer' => 'Career changer',
    ];

    public const OPPORTUNITIES = [
        'internship' => 'Internship', 'apprenticeship' => 'Apprenticeship',
        'trainee' => 'Trainee role', 'entry_level' => 'Entry-level job',
    ];

    public const SCHEDULES = [
        'full_time' => 'Full-time', 'part_time' => 'Part-time', 'evenings' => 'Evenings',
        'weekends' => 'Weekends', 'school_breaks' => 'School breaks',
    ];

    // Only these fields are needed on directory and employer search cards.
    public const SUMMARY = ['career_stage', 'training_program', 'practical_skills', 'opportunity_types'];

    public static function rules(): array
    {
        $month = ['nullable', 'string', 'date_format:Y-m', 'regex:/^(19|20)\d{2}-\d{2}$/D'];
        $tags = ['bail', 'nullable', 'string', 'max:1000', function (string $field, string $value, Closure $fail) {
            $items = explode(',', $value);
            if (count($items) > 20 || collect($items)->contains(fn ($item) => blank($item) || mb_strlen(trim($item)) > 80)) {
                $fail('Enter up to 20 comma-separated items for :attribute, with 1–80 characters each.');
            }
        }];

        return [
            'career_stage' => ['nullable', 'string', Rule::in(array_keys(self::STAGES))],
            'school_name' => 'nullable|string|max:150',
            'show_school' => 'sometimes|boolean',
            'training_program' => 'nullable|string|max:150',
            'graduation_month' => $month,
            'available_from' => $month,
            'practical_skills' => $tags,
            'certifications_in_progress' => $tags,
            'opportunity_types' => ['sometimes', 'array', 'list', 'max:'.count(self::OPPORTUNITIES)],
            'opportunity_types.*' => ['string', 'distinct', Rule::in(array_keys(self::OPPORTUNITIES))],
            'schedule_preferences' => ['sometimes', 'array', 'list', 'max:'.count(self::SCHEDULES)],
            'schedule_preferences.*' => ['string', 'distinct', Rule::in(array_keys(self::SCHEDULES))],
        ];
    }

    public static function apply(CandidateProfile $profile, array $data): void
    {
        // An older editor may omit this section. An explicit blank stage removes it.
        if (! array_key_exists('career_stage', $data)) {
            return;
        }
        $profile->career_stage = $data['career_stage'];
        if (! $profile->career_stage) {
            $data = [];
        }
        foreach (['school_name', 'training_program', 'graduation_month', 'available_from'] as $field) {
            $profile->$field = $data[$field] ?? null;
        }
        $profile->show_school = filled($profile->school_name) && ($data['show_school'] ?? false);
        foreach (['practical_skills', 'certifications_in_progress'] as $field) {
            $items = collect(explode(',', $data[$field] ?? ''))->map(fn ($item) => trim($item))
                ->unique(fn ($item) => Str::lower($item));
            $profile->$field = $items->implode(', ') ?: null;
        }
        foreach (['opportunity_types', 'schedule_preferences'] as $field) {
            $profile->$field = filled($data[$field] ?? null) ? $data[$field] : null;
        }
    }
}
