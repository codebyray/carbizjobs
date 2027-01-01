<?php

namespace App\Actions;

use App\Models\CandidateProfile;
use App\Models\User;
use App\Support\AutomotiveDetails;
use App\Support\EarlyCareer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SearchCandidates
{
    public const FIELDS = [
        'skills' => 'Skills',
        'specialties' => 'Automotive specialties',
        'credentials' => 'Licenses and certifications',
        'target_roles' => 'Desired roles',
    ];

    public const EARLY = [
        'career_stage' => ['Career stage', EarlyCareer::STAGES],
        'opportunity' => ['Seeking', EarlyCareer::OPPORTUNITIES],
        'schedule' => ['Preferred schedule', EarlyCareer::SCHEDULES],
    ];

    public const MONTHS = [
        'graduating_from' => 'Graduation from',
        'graduating_by' => 'Graduation through',
        'available_by' => 'Available by',
    ];

    public const TIMING = ['graduation_month', 'available_from', 'schedule_preferences'];

    public static function filters(Request $request): array
    {
        $early = array_fill_keys(array_keys(self::MONTHS), ['nullable', 'string', 'date_format:Y-m', 'regex:/^(19|20)\d{2}-\d{2}$/D']);
        foreach (self::EARLY as $key => [, $options]) {
            $early[$key] = ['nullable', 'string', Rule::in(array_keys($options))];
        }
        if ($request->filled('graduating_from')) {
            $early['graduating_by'][] = 'after_or_equal:graduating_from';
        }
        $data = $request->validate($early + [
            'q' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:80',
            'state' => 'nullable|string|size:2|alpha:ascii',
            'availability' => ['nullable', Rule::in(array_keys(CandidateProfile::AVAILABILITY))],
            'workplace' => ['nullable', Rule::in(array_keys(CandidateProfile::WORKPLACES))],
            'updated' => 'nullable|integer|in:7,30,90',
            'reviewed' => 'nullable|boolean',
            'contactable' => 'nullable|boolean',
            'unsaved' => 'nullable|boolean',
            'sort' => 'nullable|in:updated,name',
        ] + array_fill_keys(array_keys(self::FIELDS), ['nullable', 'string', 'max:100', 'regex:/^[^,]*(,[^,]*){0,4}$/u']), [
            'regex' => 'Enter up to five comma-separated terms per field.',
        ]);

        return array_filter($data, fn ($value) => filled($value));
    }

    public static function directory(User $viewer): Builder
    {
        return CandidateProfile::visibleTo($viewer)->where('discoverable', true)
            ->where('user_id', '!=', $viewer->id);
    }

    public function results(User $viewer, array $filters): Builder
    {
        $approved = CandidateProfile::approvedEmployer($viewer);
        $profiles = self::directory($viewer)->matching($filters['q'] ?? '', $approved)
            ->with(['certifications' => fn ($certs) => $certs->forDisplay($approved)]);
        if (array_intersect_key($filters, self::EARLY + self::MONTHS)) {
            $profiles->whereNotNull('career_stage');
            if (isset($filters['career_stage'])) {
                $profiles->where('career_stage', $filters['career_stage']);
            }
            foreach (['opportunity' => 'opportunity_types', 'schedule' => 'schedule_preferences'] as $key => $column) {
                if (isset($filters[$key])) {
                    $profiles->whereJsonContains($column, $filters[$key]);
                }
            }
            foreach (['graduating_from' => ['graduation_month', '>='], 'graduating_by' => ['graduation_month', '<='], 'available_by' => ['available_from', '<=']] as $key => [$column, $operator]) {
                if (isset($filters[$key])) {
                    $profiles->where($column, $operator, $filters[$key]);
                }
            }
        }
        if ($filters['reviewed'] ?? false) {
            // Each requested code must carry its own badge. Profile text cannot satisfy this filter.
            $codes = array_filter(array_map('trim', explode(',', $filters['credentials'] ?? '')), 'strlen');
            foreach ($codes ?: ['ASE'] as $term) {
                $code = strtoupper(AutomotiveDetails::key('ase_certifications', $term));
                $profiles->withReviewedCredential($approved, $code === 'ASE' ? null : $code);
            }
            unset($filters['credentials']);
        }
        foreach (['availability', 'workplace', 'state'] as $key) {
            if (isset($filters[$key])) {
                $key === 'state'
                    ? $profiles->where('state_code', strtoupper($filters[$key]))
                    : $profiles->where($key, $filters[$key]);
            }
        }
        // Match only explicitly shared professional fields. Treat SQL wildcards literally.
        foreach (['city', ...array_keys(self::FIELDS)] as $column) {
            $value = $filters[$column] ?? '';
            $terms = $column === 'city' ? [$value] : explode(',', $value);
            foreach (array_filter(array_map('trim', $terms), 'strlen') as $term) {
                if ($column === 'credentials') {
                    $profiles->matchingCredential($term, $approved);

                    continue;
                }
                $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $profiles->where(function ($query) use ($column, $pattern) {
                    $query->whereRaw("$column LIKE ? ESCAPE '!'", [$pattern]);
                    if ($column === 'skills') {
                        $query->orWhereRaw("practical_skills LIKE ? ESCAPE '!'", [$pattern]);
                    }
                });
            }
        }
        if ($filters['contactable'] ?? false) {
            $profiles->contactableBy($viewer);
        }
        if ($filters['unsaved'] ?? false) {
            $profiles->whereDoesntHave('saves', fn ($q) => $q->where('user_id', $viewer->id));
        }

        return $profiles->when($filters['updated'] ?? null, fn ($q, $days) => $q->where('updated_at', '>=', now()->subDays((int) $days)))
            ->select(['id', 'user_id', 'handle', 'display_name', 'headline', 'city', 'state_code', 'photo',
                'availability', 'workplace', 'updated_at', ...EarlyCareer::SUMMARY, ...self::TIMING, ...array_keys(self::FIELDS)])
            ->withBookmark($viewer)
            ->when(($filters['sort'] ?? 'updated') === 'updated', fn ($q) => $q->latest('updated_at'))
            ->orderBy('display_name')->orderBy('id');
    }
}
