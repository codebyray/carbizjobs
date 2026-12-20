<?php

namespace App\Services\Feeds;

use Illuminate\Support\Str;

final class FeedPolicy
{
    public const DEFAULT_TITLES = "automotive service advisor\nautomotive master technician\nautomotive sales consultant\nautomotive parts\nautomotive service manager\nautomotive finance manager\nauto body technician";

    private const CATEGORIES = [
        'service advisor' => 'service-advisor', 'service manager' => 'service-management',
        'fixed operations' => 'fixed-operations', 'finance manager' => 'fi-management',
        'sales manager' => 'sales-management', 'internet sales' => 'internet-sales',
        'car sales' => 'vehicle-sales', 'sales' => 'vehicle-sales', 'parts manager' => 'parts-management',
        'parts delivery' => 'parts-delivery', 'parts' => 'parts-counter', 'warranty' => 'warranty',
        'lube' => 'lube-technician', 'diesel' => 'diesel-technician', 'ev technician' => 'ev-technician',
        'auto body' => 'body-repair', 'collision' => 'body-repair', 'detailer' => 'detailing',
        'lot attendant' => 'lot-operations', 'mechanic' => 'automotive-technician',
        'technician' => 'automotive-technician', 'automotive tech' => 'automotive-technician',
        'general manager' => 'general-management', 'bdc' => 'business-development',
        'accounting' => 'accounting', 'title clerk' => 'title-registration',
    ];

    public readonly array $values;

    public function __construct(public readonly string $driver, array $settings)
    {
        $api = $driver === 'thejobsapi';
        $this->values = $settings + [
            'batch_limit' => $api ? 75 : ($driver === 'live' ? 10 : 2500),
            'monthly_records' => 9500, 'monthly_requests' => 4500,
            'lifetime_days' => $api ? 30 : null,
            'retention_days' => null,
            'include' => $api ? self::DEFAULT_TITLES : '',
            'exclude' => $api ? "software engineer\naerospace\nrailcar\naircraft\ndata center" : '',
            'employers' => '', 'mapping' => '',
        ];
    }

    public function lines(string $key): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $this->values[$key] ?? '')), 'strlen'));
    }

    public function titleQuery(): string
    {
        $terms = $this->lines('include');
        if (! $terms) {
            throw new FeedException('Set at least one automotive title phrase before importing.');
        }

        return implode(' OR ', array_map(fn ($term) => '"'.$term.'"', $terms));
    }

    private function words(string $s): string
    {
        return ' '.Str::of($s)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish().' ';
    }

    public function allows(string $title, string $company): bool
    {
        $text = $this->words($title);
        foreach ($this->lines('employers') as $name) {
            if (str_contains($this->words($company), $this->words($name))) {
                return false;
            }
        }
        foreach ($this->lines('exclude') as $phrase) {
            if (str_contains($text, $this->words($phrase))) {
                return false;
            }
        }
        $include = $this->lines('include');
        foreach ($include as $phrase) {
            if (str_contains($text, $this->words($phrase))) {
                return true;
            }
        }

        return ! $include;
    }

    public function category(string $title, ?string $given): string
    {
        $text = $this->words($title);
        foreach ($this->lines('mapping') as $line) {
            [$phrase, $slug] = array_map('trim', explode('=', $line, 2));
            if (str_contains($text, $this->words($phrase))) {
                return $slug;
            }
        }
        if ($given !== null) {
            return $given;
        }
        foreach (self::CATEGORIES as $phrase => $slug) {
            if (str_contains($text, $this->words($phrase))) {
                return $slug;
            }
        }

        return 'other-automotive';
    }
}
