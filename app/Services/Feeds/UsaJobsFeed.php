<?php

namespace App\Services\Feeds;

use App\Models\State;
use Carbon\CarbonImmutable;
use Throwable;

final class UsaJobsFeed
{
    private const BASE = 'https://data.usajobs.gov/api/historicjoa';

    private const EASTERN = 'America/New_York';

    public function __construct(private FeedClient $client) {}

    public function rows(): array
    {
        // HistoricJoa also contains currently open announcements. Series 5823 is Automotive Mechanic.
        $query = ['PositionSeries' => '5823', 'StartPositionCloseDate' => now(self::EASTERN)->toDateString()];
        $rows = [];
        $total = null;
        $seen = [];
        $states = State::pluck('code', 'name')->all();
        do {
            $page = $this->client->get(self::BASE.'?'.http_build_query($query));
            $items = $page['data'] ?? null;
            if (! is_array($items) || ! array_is_list($items) || count($rows) + count($items) > 2500) {
                throw new FeedException('Invalid or oversized USAJOBS response.');
            }
            $total ??= $page['paging']['metadata']['totalCount'] ?? null;
            foreach ($items as $item) {
                $rows[] = $this->map($item, $states);
            }

            $next = $page['paging']['next'] ?? null;
            if (! $next && ! empty($page['paging']['metadata']['continuationToken'])) {
                throw new FeedException('USAJOBS omitted a continuation page.');
            }
            if ($next) {
                // Only reuse the opaque cursor. Never follow a URL from the response.
                parse_str((string) parse_url($next, PHP_URL_QUERY), $params);
                $cursor = array_change_key_case($params)['continuationtoken'] ?? null;
                if (! is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || ! $items) {
                    throw new FeedException('Invalid USAJOBS pagination.');
                }
                $seen[$cursor] = true;
                $query['continuationtoken'] = $cursor;
            }
        } while ($next);

        if (($total !== null && (int) $total !== count($rows)) || ($total === null && count($rows) >= 1000)) {
            throw new FeedException('Incomplete USAJOBS response.');
        }

        return $rows;
    }

    private function map(array $item, array $states): ?array
    {
        $fields = array_change_key_case($item);
        foreach (['jobcategories', 'positionlocations', 'hiringpaths', 'positionopeningstatus', 'usajobscontrolnumber'] as $key) {
            if (! array_key_exists($key, $fields)) {
                throw new FeedException('USAJOBS returned an incomplete announcement.');
            }
        }

        if ($fields['positionopeningstatus'] !== 'Accepting applications'
            || ! in_array('5823', array_column($fields['jobcategories'], 'series'))
            || ! in_array('The public', array_column($fields['hiringpaths'], 'hiringPath'), true)) {
            return null;
        }

        $locations = [];
        foreach ($fields['positionlocations'] as $place) {
            $state = $states[$place['positionLocationState'] ?? ''] ?? null;
            $city = trim($place['positionLocationCity'] ?? '');
            if (($place['positionLocationCountry'] ?? '') === 'United States' && $state && $city !== '') {
                $locations[] = [$city, $state];
            }
        }
        if (! $locations) {
            return null;
        }

        $id = (string) $fields['usajobscontrolnumber'];
        if (! ctype_digit($id)) {
            throw new FeedException('Invalid USAJOBS control number.');
        }

        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $fields['positionopendate'], self::EASTERN);
            $close = $fields['positionclosedate'];
            if (! empty($fields['positionexpiredate'])) {
                $close = min($close, $fields['positionexpiredate']);
            }
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $close, self::EASTERN)->addDay();
            if ($start->toDateString() !== $fields['positionopendate'] || $end->subDay()->toDateString() !== $close) {
                throw new FeedException('Invalid date.');
            }
        } catch (Throwable) {
            throw new FeedException('Invalid USAJOBS announcement dates.');
        }

        $basis = match ($fields['salarytype'] ?? null) {
            'Per Hour' => 'hourly',
            'Per Year' => 'annual',
            default => null,
        };
        $cents = static fn ($salary) => $basis && is_numeric($salary) && $salary > 0 ? (int) round($salary * 100) : null;
        $url = 'https://www.usajobs.gov/job/'.$id;
        $summary = count($locations) > 1
            ? 'US locations include '.implode(' · ', array_map(fn ($place) => implode(', ', $place), array_slice($locations, 0, 8))).'. See the announcement for all locations.'
            : null;

        return [
            'id' => $id, 'title' => $fields['positiontitle'],
            'company' => ($fields['hiringagencyname'] ?? null) ?: ($fields['hiringdepartmentname'] ?? null),
            'country' => 'US', 'industry' => 'automotive', 'category' => 'automotive-technician',
            'city' => $locations[0][0], 'state' => $locations[0][1],
            'employment_type' => match (strtolower($fields['workschedule'] ?? '')) {
                'full-time' => 'full-time',
                'part-time' => 'part-time',
                default => 'other',
            },
            'summary' => $summary, 'url' => $url,
            'published_at' => $start->toIso8601String(), 'expires_at' => $end->toIso8601String(),
            'pay_basis' => $basis,
            'pay_min_cents' => $cents($fields['minimumsalary'] ?? null),
            'pay_max_cents' => $cents($fields['maximumsalary'] ?? null),
        ];
    }
}
