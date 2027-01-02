<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Support\EmployerDiscovery;
use App\Support\WorkplaceProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class EmployerDiscoveryTraffic
{
    public const SOURCES = [
        'directory' => 'Employer directory',
        'employer_compare' => 'Employer comparison',
        'employer_matches' => 'Personalized matches',
        'employer_recent' => 'Recently hiring',
    ];

    public static function features(): array
    {
        return array_merge(...array_values(WorkplaceProfile::FEATURES)) + [
            'service_bays' => 'Minimum service bays',
            'technicians' => 'Minimum technicians',
            'climate' => 'Shop climate',
        ];
    }

    // Keep the displayed openings and repeat protection in the session only. The database
    // receives daily totals, never a person, a comparison set or a search string.
    public static function shown(Request $request, string $source, iterable $cards, ?EmployerDiscovery $filters = null): void
    {
        if (! self::countable($request)) {
            return;
        }

        $metrics = ['shown'];
        if ($filters?->filtersWorkplace()) {
            $metrics[] = 'filtered';
            $selected = [...($filters->filters['features'] ?? []), ...array_keys($filters->filters)];
            foreach (array_intersect(array_keys(self::features()), $selected) as $key) {
                $metrics[] = 'feature_'.$key;
            }
        }

        $day = now('UTC')->toDateString();
        $seen = self::seen($request, $day);
        $rows = [];
        foreach ($cards as $card) {
            $company = $card instanceof JobListing ? $card->employer : $card;
            if ($request->user()?->id === $company->user_id) {
                continue;
            }
            $key = self::key($source, $company);
            $ids = $card instanceof JobListing ? [$card->id] : $company->publicOpenings->modelKeys();
            $seen[$key]['jobs'] = array_slice(array_unique([...($seen[$key]['jobs'] ?? []), ...$ids]), -12);
            self::add($rows, $seen[$key], $company, $source, $day, $metrics);
        }
        self::store($request, $day, $seen, $rows);
    }

    public static function eligible(Request $request, string $source, JobListing $job): bool
    {
        if ($job->is_confidential || ! self::countable($request)) {
            return false;
        }
        if (in_array($source, ['employer_matches', 'employer_recent'], true) && ! $request->user()?->can('candidate-portal')) {
            return false;
        }

        $seen = self::seen($request, now('UTC')->toDateString());

        return in_array($job->id, $seen[self::key($source, $job->employer)]['jobs'] ?? [], true);
    }

    public static function profile(Request $request, Employer $company): void
    {
        $source = $request->query('via');
        if (is_string($source) && isset(self::SOURCES[$source])) {
            self::engage($request, $company, $source, true);
        }
    }

    public static function opening(Request $request, JobListing $job, string $source): void
    {
        if (isset(self::SOURCES[$source]) && self::eligible($request, $source, $job)) {
            self::engage($request, $job->employer, $source, false);
        }
    }

    private static function engage(Request $request, Employer $company, string $source, bool $profile): void
    {
        $day = now('UTC')->toDateString();
        $seen = self::seen($request, $day);
        $key = self::key($source, $company);
        if (! isset($seen[$key]['shown']) || ! self::countable($request) || $request->user()?->id === $company->user_id) {
            return;
        }
        $metrics = ['engaged'];
        if ($profile) {
            $metrics[] = 'profile';
            if ($request->query('workplace') === '1' && isset($seen[$key]['filtered'])) {
                $metrics[] = 'workplace';
            }
        }
        $rows = [];
        self::add($rows, $seen[$key], $company, $source, $day, $metrics);
        self::store($request, $day, $seen, $rows);
    }

    private static function countable(Request $request): bool
    {
        return ListingView::humanRequest($request) && ! $request->user()?->can('admin.access');
    }

    private static function key(string $source, Employer $company): string
    {
        return $source.'.'.$company->id.'.'.$company->user_id;
    }

    private static function seen(Request $request, string $day): array
    {
        $history = $request->session()->get('employer_discovery');

        return ($history['day'] ?? null) === $day ? $history['seen'] : [];
    }

    private static function add(array &$rows, array &$entry, Employer $company, string $source, string $day, array $metrics): void
    {
        foreach ($metrics as $metric) {
            if (! isset($entry[$metric])) {
                $entry[$metric] = true;
                $rows[] = ['employer_id' => $company->id, 'owner_id' => $company->user_id, 'active_on' => $day,
                    'source' => $source, 'metric' => $metric, 'total' => 1];
            }
        }
    }

    private static function store(Request $request, string $day, array $seen, array $rows): void
    {
        foreach (array_chunk($rows, 150) as $batch) {
            DB::table('employer_discovery_days')->upsert($batch,
                ['employer_id', 'owner_id', 'active_on', 'source', 'metric'], ['total' => DB::raw('total + 1')]);
        }
        $request->session()->put('employer_discovery', ['day' => $day, 'seen' => array_slice($seen, -200, null, true)]);
    }
}
