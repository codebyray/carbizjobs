<?php

namespace App\Services\Feeds;

use App\Models\State;
use App\Models\ZipCode;
use App\Rules\PublicWebLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class JobsApiJob
{
    private array $states;

    public function __construct()
    {
        $this->states = State::pluck('code', 'name')->all();
    }

    public function map(array $item, FeedPolicy $policy): ?array
    {
        if (! is_int($item['id'] ?? null) || empty($item['title']) || ! is_string($item['title']) || ! isset($item['country'])) {
            throw new FeedException('Missing job ID, title or country.');
        }
        $company = $item['organization'] ?? '';
        $title = $item['title'];
        $url = $item['url'] ?? null;
        $host = is_string($url) ? strtolower((string) parse_url($url, PHP_URL_HOST)) : '';
        if ($item['country'] !== 'US' || ! is_string($company) || blank($company)
            || ! $policy->allows($title, $company) || ! $host
            || $host !== strtolower($item['source_domain'] ?? '')
            || Validator::make(['url' => $url], ['url' => ['required', 'starts_with:https://', new PublicWebLink]])->fails()) {
            return null;
        }

        // Ambiguous titles must also have automotive context.
        if (! preg_match('/\b(auto|automotive|dealership|motors|vehicle|vehicles|car|cars|lube|collision|tire|toyota|honda|ford|kia|nissan|chevrolet|bmw|hyundai|lexus|jeep|subaru|dodge|mazda|audi|volkswagen)\b/i', $title.' '.$company.' '.($item['description_text'] ?? ''))) {
            return null;
        }
        $locations = [];
        $remote = ($item['location_type'] ?? null) === 'TELECOMMUTE' || strtolower($item['work_arrangement'] ?? '') === 'remote';
        foreach ($item['locations'] ?? [] as $place) {
            $address = $place['address'] ?? [];
            if (! in_array($address['addressCountry'] ?? '', ['US', 'USA', 'United States', 'United States of America'], true)) {
                continue;
            }
            $region = $address['addressRegion'] ?? '';
            $state = $this->states[$region] ?? strtoupper($region);
            $city = trim($address['addressLocality'] ?? '');
            if (in_array($state, $this->states, true) && ($remote || filled($city))) {
                $locations[] = [$city, $state, substr((string) ($address['postalCode'] ?? ''), 0, 5)];
            }
        }
        if (! $locations) {
            return null;
        }
        [$city, $state, $zip] = $locations[0];
        $postal = ! $remote && preg_match('/^\d{5}$/D', $zip)
            && ZipCode::whereKey($zip)->where('state_code', $state)->exists() ? $zip : null;

        $posted = $item['date_posted'] ?? $item['date_created'] ?? null;
        if (! is_string($posted) || ! preg_match('/^\d{4}-\d\d-\d\d/', $posted)) {
            throw new FeedException('Missing posting date.');
        }
        $published = CarbonImmutable::parse($posted, 'UTC')->utc();
        $end = $published->addDays($policy->values['lifetime_days']);
        if (filled($item['date_valid_through'] ?? null)) {
            $end = $end->min(CarbonImmutable::parse($item['date_valid_through'], 'UTC'));
        }

        $salary = $item['salary'] ?? [];
        $pay = $salary['value'] ?? [];
        $basis = ($salary['currency'] ?? null) === 'USD' ? match ($pay['unitText'] ?? null) {
            'HOUR' => 'hourly', 'YEAR' => 'annual', default => null,
        } : null;
        $cents = static fn ($n) => $basis && is_numeric($n) && $n > 0 && $n <= 42949672 ? (int) round($n * 100) : null;
        $min = $cents($pay['minValue'] ?? $pay['value'] ?? null);
        $max = $cents($pay['maxValue'] ?? $pay['value'] ?? null);
        if ($max !== null && $min > $max) {
            $min = $max = null;
        }

        return [
            'id' => (string) $item['id'], 'industry' => 'automotive', 'country' => 'US', 'title' => Str::limit($title, 200, ''),
            'company' => Str::limit($company, 200, ''), 'url' => $url,
            'employment_type' => match ($item['employment_type'][0] ?? null) {
                'FULL_TIME' => 'full-time', 'PART_TIME' => 'part-time', 'CONTRACTOR' => 'contract',
                'INTERN' => 'internship', 'TEMPORARY' => 'temporary', default => 'other',
            },
            'workplace' => $remote ? 'remote' : (strtolower($item['work_arrangement'] ?? '') === 'hybrid' ? 'hybrid' : 'onsite'),
            'eligible_states' => $remote ? array_values(array_unique(array_column($locations, 1))) : null,
            'city' => $remote ? null : $city, 'state' => $remote ? null : $state, 'zip' => $postal,
            'summary' => Str::limit(Str::squish(strip_tags($item['description_text'] ?? '')), 600),
            'pay_basis' => $basis, 'pay_min_cents' => $min, 'pay_max_cents' => $max,
            'published_at' => $published->toIso8601String(), 'expires_at' => $end->toIso8601String(),
        ];
    }
}
