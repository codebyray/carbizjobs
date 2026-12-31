<?php

namespace App\Services;

use App\Enums\Workplace;
use App\Models\JobListing;
use App\Models\State;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class SalaryInsights
{
    public const MIN_OWNERS = 5;

    public const BASES = [
        'hourly' => ['Hourly', 'per clock hour'],
        'flat_rate' => ['Flat rate', 'per flagged hour'],
        'annual' => ['Annual salary', 'per year'],
    ];

    private static function eligible(): Builder
    {
        return JobListing::discoverable()
            ->join('employers as company', 'company.id', '=', 'job_listings.employer_id')
            ->where('job_listings.is_confidential', false)
            ->whereHas('category', fn ($q) => $q->where('is_active', true)
                ->whereHas('department', fn ($d) => $d->where('is_active', true)))
            ->whereHas('employmentType', fn ($q) => $q->where('slug', 'full-time')->where('is_active', true))
            ->whereIn('pay_basis', array_keys(self::BASES))
            ->where('pay_min_cents', '>', 0)
            ->whereColumn('pay_max_cents', '>=', 'pay_min_cents');
    }

    // The directory needs only qualifying role IDs, never individual pay data.
    public static function availableRoles(): Collection
    {
        return self::eligible()->groupBy('job_category_id', 'pay_basis')
            ->havingRaw('count(distinct company.user_id) >= ?', [self::MIN_OWNERS])
            ->pluck('job_category_id')->unique();
    }

    private static function rows(array $roles, ?JobListing $benchmark = null): iterable
    {
        return self::eligible()->whereIn('job_category_id', $roles)
            ->when($benchmark, fn ($q) => $q->where('company.user_id', '!=', $benchmark->employer->user_id)
                ->where('pay_basis', $benchmark->pay_basis))
            ->select(['job_listings.id', 'job_category_id', 'company.user_id', 'job_listings.city',
                'job_listings.state_code', 'workplace', 'pay_basis', 'pay_min_cents', 'pay_max_cents'])
            ->orderBy('job_listings.id')->toBase()->cursor();
    }

    private static function areas(object $row): array
    {
        $areas = ['US' => 'United States'];
        if ($row->state_code && ! in_array($row->workplace, [Workplace::Remote, Workplace::Remote->value], true)) {
            $areas[$row->state_code] = $row->state_code;
            $city = Str::slug($row->city ?? '');
            if ($city !== '') {
                $areas[$row->state_code.'/'.$city] = $row->city;
            }
        }

        return $areas;
    }

    public static function markets(int $role, ?JobListing $benchmark = null): array
    {
        return self::groupedMarkets([$role], false, $benchmark)[$role] ?? [];
    }

    // Read a whole department in one pass without calculating unused state and city medians.
    public static function nationalRanges(array $roles): array
    {
        return array_map(fn ($markets) => $markets['US']['ranges'], self::groupedMarkets($roles, true));
    }

    private static function groupedMarkets(array $roles, bool $nationalOnly, ?JobListing $benchmark = null): array
    {
        $groups = $labels = $markets = [];
        $target = $benchmark ? self::areas($benchmark) : null;
        foreach (self::rows($roles, $benchmark) as $row) {
            $areas = $nationalOnly ? ['US' => 'United States'] : self::areas($row);
            foreach ($areas as $area => $label) {
                if ($target && ! isset($target[$area])) {
                    continue;
                }
                $labels[$area] ??= $label;
                // Count the same pay band only once per owner, even across locations.
                $groups[$row->job_category_id][$area][$row->pay_basis][$row->user_id][$row->pay_min_cents.'-'.$row->pay_max_cents] = [
                    $row->pay_min_cents, $row->pay_max_cents, ($row->pay_min_cents + $row->pay_max_cents) / 2,
                ];
            }
        }

        foreach ($groups as $role => $areas) {
            foreach ($areas as $area => $bases) {
                foreach (self::BASES as $basis => [$label, $unit]) {
                    $owners = $bases[$basis] ?? [];
                    if (count($owners) < self::MIN_OWNERS) {
                        continue;
                    }

                    [$low, $high, $mid] = self::medians(array_map(self::medians(...), $owners));
                    $markets[$role][$area]['label'] = $labels[$area];
                    $markets[$role][$area]['ranges'][$basis] = [
                        'label' => $label, 'unit' => $unit, 'owners' => count($owners),
                        'range' => self::usd($low).($low === $high ? '' : ' – '.self::usd($high)),
                        'midpoint' => self::usd($mid), 'mid_cents' => $mid,
                    ];
                }
            }
        }

        return $markets;
    }

    private static function medians(array $ranges): array
    {
        $values = collect($ranges);

        return [$values->median(0), $values->median(1), $values->median(2)];
    }

    private static function usd(float $cents): string
    {
        $value = (int) round($cents);

        return '$'.number_format($value / 100, $value % 100 ? 2 : 0);
    }

    public static function benchmark(JobListing $listing): array
    {
        $basis = $listing->pay_basis?->value;
        if (! $listing->category?->is_active || ! $listing->category->department?->is_active) {
            return [];
        }
        $guide = route('salaries.show', $listing->category->slug);
        if (! isset(self::BASES[$basis]) || $listing->employmentType?->slug !== 'full-time') {
            return ['guide' => $guide, 'notice' => 'Benchmarks cover full-time hourly, flat-rate and annual pay.'];
        }
        if (! $listing->pay_min_cents || ! $listing->pay_max_cents) {
            return ['guide' => $guide, 'notice' => 'Enter both pay limits to compare your range. For a fixed rate, use the same amount twice.'];
        }

        $markets = self::markets($listing->job_category_id, $listing);
        foreach (array_reverse(self::areas($listing), true) as $area => $label) {
            $range = $markets[$area]['ranges'][$basis] ?? null;
            if (! $range) {
                continue;
            }
            $place = match (true) {
                $area === 'US' => 'United States',
                str_contains($area, '/') => $label.', '.$listing->state_code,
                default => $listing->state?->name ?? $label,
            };
            if ($area !== 'US' && $listing->state) {
                $guide = route('salaries.show', array_filter([$listing->category->slug,
                    Str::slug($listing->state->name), str_contains($area, '/') ? Str::after($area, '/') : null]));
            }
            $mid = ($listing->pay_min_cents + $listing->pay_max_cents) / 2;
            $change = (int) round(($mid / $range['mid_cents'] - 1) * 100);
            $comparison = $change === 0 ? 'within 0.5% of' : abs($change).'% '.($change > 0 ? 'above' : 'below');

            return compact('guide', 'place', 'range', 'comparison') + ['offer' => self::usd($mid)];
        }

        return ['guide' => $guide, 'notice' => 'Too few other employers have posted comparable ranges for this role and pay type.'];
    }

    // Assign each qualifying URL to the sitemap page holding its first eligible listing.
    public static function sitemap(Collection $jobs): array
    {
        $roles = $jobs->pluck('category.slug', 'job_category_id')->filter();
        $states = State::pluck('name', 'code');
        $ids = $jobs->pluck('id')->flip();
        $owners = $first = $urls = [];
        foreach (self::rows($roles->keys()->all()) as $row) {
            $role = $roles[$row->job_category_id];
            foreach (self::areas($row) as $area => $label) {
                $key = $role.'|'.$area;
                $first[$key] ??= $row->id;
                if (! isset($ids[$first[$key]]) || isset($urls[$key])) {
                    continue;
                }
                $owners[$key][$row->pay_basis][$row->user_id] = true;
                if (count($owners[$key][$row->pay_basis]) < self::MIN_OWNERS) {
                    continue;
                }
                $path = [$role];
                if ($area !== 'US') {
                    if (! isset($states[$row->state_code])) {
                        continue;
                    }
                    $path[] = Str::slug($states[$row->state_code]);
                    if (str_contains($area, '/')) {
                        $path[] = Str::after($area, '/');
                    }
                }
                $urls[$key] = route('salaries.show', $path);
            }
        }

        return array_values($urls);
    }
}
