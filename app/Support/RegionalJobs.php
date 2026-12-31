<?php

namespace App\Support;

use App\Enums\Workplace;
use App\Models\JobListing;
use App\Models\State;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class RegionalJobs
{
    public static function listings(): Builder
    {
        return JobListing::discoverable()->whereNotNull('state_code')->where('workplace', '!=', Workplace::Remote);
    }

    public static function states(): Collection
    {
        $counts = self::listings()->select('state_code')->selectRaw('count(*) as openings')
            ->groupBy('state_code')->pluck('openings', 'state_code');

        return State::whereIn('code', $counts->keys())->orderBy('name')->get()
            ->each(fn (State $state) => $state->openings = (int) $counts[$state->code]);
    }

    // Start from real inventory, never a cross product of ZIP codes and departments.
    // Group in SQL, then merge city spellings that share a URL slug.
    public static function inventory(array $codes): array
    {
        $groups = self::listings()->whereIn('state_code', $codes)
            ->join('job_categories as c', 'c.id', '=', 'job_listings.job_category_id')
            ->join('departments as d', 'd.id', '=', 'c.department_id')
            ->select(['state_code', 'city', 'c.slug as category', 'c.name as role', 'c.is_active as category_active',
                'd.slug as department', 'd.name as team', 'd.is_active as department_active'])
            ->selectRaw('count(*) as total, min(job_listings.id) as first_id,
                min(employer_id) as first_owner, max(employer_id) as last_owner, min(title) as first_title, max(title) as last_title')
            ->groupBy('state_code', 'city', 'c.slug', 'c.name', 'c.is_active', 'd.slug', 'd.name', 'd.is_active')
            ->orderBy('state_code')->orderBy('city')->toBase()->cursor();

        $regions = [];
        foreach ($groups as $group) {
            $code = $group->state_code;
            $slug = Str::slug($group->city ?? '');
            self::addRegion($regions[$code], $group);
            if ($slug !== '') {
                $regions[$code]['cities'][$slug]['names'][$group->city] = $group->city;
                self::addRegion($regions[$code]['cities'][$slug], $group, $group->city);
            }
        }

        return $regions;
    }

    private static function addRegion(?array &$region, object $group, ?string $city = null): void
    {
        self::add($region['all'], $group, $city);
        if ($group->category_active && $group->department_active) {
            self::add($region['departments'][$group->department], $group, $group->team);
            self::add($region['categories'][$group->category], $group, $group->role);
            $region['categories'][$group->category]['department'] = $group->department;
        }
    }

    private static function add(?array &$bucket, object $group, ?string $label = null): void
    {
        $bucket ??= [
            'label' => $label, 'count' => 0, 'first' => $group->first_id, 'varied' => false,
            'owner' => $group->first_owner, 'title' => $group->first_title,
        ];
        $bucket['count'] += $group->total;
        $bucket['first'] = min($bucket['first'], $group->first_id);
        $bucket['varied'] = $bucket['varied'] || $group->first_owner !== $group->last_owner
            || $group->first_title !== $group->last_title || $bucket['owner'] !== $group->first_owner
            || $bucket['title'] !== $group->first_title;
    }

    public static function qualifies(array $bucket, bool $department = false): bool
    {
        return $bucket['varied'] && $bucket['count'] >= ($department ? 3 : 2);
    }

    // Each regional URL belongs to the sitemap chunk with its lowest live listing ID.
    public static function sitemap(Collection $jobs): array
    {
        $ids = $jobs->keyBy('id');
        $states = $jobs->pluck('state')->filter()->keyBy('code');
        $urls = [];
        foreach (self::inventory($states->keys()->all()) as $code => $state) {
            $slug = Str::slug($states[$code]->name);
            foreach (['' => $state] + ($state['cities'] ?? []) as $city => $region) {
                $params = ['state' => $slug];
                if ($city !== '') {
                    $params['city'] = $city;
                }
                if (isset($ids[$region['all']['first']]) && self::qualifies($region['all'])) {
                    $urls[] = route('jobs.place', $params);
                }
                foreach ($region['categories'] ?? [] as $category => $bucket) {
                    if (isset($ids[$bucket['first']]) && self::qualifies($bucket)) {
                        $urls[] = route('jobs.category.place', ['category' => $category] + $params);
                    }
                }
                foreach ($region['departments'] ?? [] as $department => $bucket) {
                    if (isset($ids[$bucket['first']]) && self::qualifies($bucket, true)) {
                        $urls[] = route('jobs.department.place', ['department' => $department] + $params);
                    }
                }
            }
        }

        return $urls;
    }
}
