<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Support\WorkplaceProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class CompanyComparison
{
    public const LIMIT = 4;

    public const PREVIEW = 3;

    // Resolve IDs against the live career page policy, including between openings.
    public static function companies(array $ids, bool $details = false): Collection
    {
        if (! $ids) {
            return collect();
        }

        $query = Employer::publicCareers()->whereKey($ids)->select('id', 'name', 'business_type');
        if ($details) {
            $query->addSelect(['profile_slug', 'logo_path', 'user_id', 'created_at', 'status', 'city', 'state_code',
                'career_locations', 'workplace_profile', 'benefits', 'career_growth', 'culture'])
                ->withCount('publicOpenings')
                ->with(['publicOpenings' => fn ($jobs) => $jobs
                    ->select(['id', 'employer_id', 'title', 'workplace', 'eligible_states', 'city', 'state_code',
                        'pay_basis', 'pay_min_cents', 'pay_max_cents', 'pay_notes'])
                    ->orderByRaw('case when pay_min_cents is not null or pay_max_cents is not null then 0 else 1 end')
                    ->latest('published_at')->latest('id')->limit(self::PREVIEW)]);
        }

        $found = $query->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $found->get($id))->filter()->keyBy('id');
    }

    public static function choices(Collection $companies): array
    {
        return $companies->map(fn (Employer $company) => [
            'key' => (string) $company->id, 'title' => $company->name, 'place' => $company->business_type?->label(),
        ])->values()->all();
    }

    public static function groups(Collection $companies): array
    {
        $ratings = EmployerReputation::publishedFor($companies->keys()->all());
        $groups = [];
        foreach ($companies as $company) {
            $trust = EmployerTrust::forCompany($company);
            $categories = $ratings[$company->id]['categories'] ?? [];
            $scores = [];
            foreach (HiringFeedback::RATINGS as $key => [$name]) {
                $score = $categories[$key] ?? null;
                $scores[$name] = $score ? number_format($score['average'], 1).'/5 · '.number_format($score['count']).' ratings' : null;
            }

            $column = [
                'Employer details' => [
                    'Business type' => $company->business_type?->label(),
                    'Business verification' => $trust?->expiresOn ? 'Valid until '.$trust->expiresOn.' UTC' : null,
                    'Member since' => $trust?->memberSince,
                    'Quick Apply response' => $trust?->responseWindow ? 'Usually responds within '.$trust->responseWindow : null,
                ],
                'Candidate hiring ratings' => $scores,
                'Main workplace' => WorkplaceProfile::facts($company->workplace_profile, includeEmpty: true),
                'Workplace and growth' => [
                    'Workplace by location' => WorkplaceProfile::sites($company),
                    'Primary location' => implode(', ', array_filter([$company->city, $company->state_code])),
                    'Work locations' => collect($company->career_locations)->map(fn ($site) => $site['name'].' · '.$site['city'].', '.$site['state'])->join("\n"),
                    'Benefits' => Str::of($company->benefits ?? '')->split('/\R/')->map(fn ($line) => trim($line))->filter()->unique()->join("\n"),
                    'Career advancement' => $company->career_growth,
                    'Workplace culture' => $company->culture,
                ],
            ];
            foreach ($column as $group => $rows) {
                foreach ($rows as $label => $cell) {
                    $groups[$group][$label][$company->id] = filled($cell) ? $cell : null;
                }
            }
        }

        // Keep core indicators visible even when none of the employers publishes them.
        $core = ['Business verification', 'Quick Apply response', 'Overall experience', 'Benefits', 'Career advancement'];
        foreach ($groups as $heading => $rows) {
            $groups[$heading] = array_filter($rows, fn ($cells, $label) => in_array($label, $core, true)
                || array_filter($cells, filled(...)), ARRAY_FILTER_USE_BOTH);
        }

        return $groups;
    }
}
