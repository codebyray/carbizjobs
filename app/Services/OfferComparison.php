<?php

namespace App\Services;

use App\Models\JobOffer;
use App\Models\OfferComparisonItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class OfferComparison
{
    public const BASES = [
        'hourly' => 'Hourly', 'flat_rate' => 'Flat rate', 'annual' => 'Annual salary',
        'base_plus_commission' => 'Base plus commission', 'commission' => 'Commission only',
    ];

    public const DEFAULTS = [
        'hours' => 40, 'weeks' => 52, 'flagged' => null, 'guarantee' => 0,
        'commission' => null, 'bonus' => 0, 'benefit_value' => 0, 'expenses' => 0,
        'days' => 0, 'miles' => 0, 'per_mile' => 0, 'parking' => 0, 'minutes' => 0,
    ];

    // Only personal assumptions are persisted for a letter. Read its exact terms
    // from the authorized version so edits never become copies of employer data.
    public static function option(OfferComparisonItem $item, ?JobOffer $letter): array
    {
        if ($item->job_offer_id && ! $letter) {
            return ['item' => $item, 'unavailable' => true];
        }

        $fields = $item->details ?? [];
        if ($letter) {
            $terms = $letter->terms;
            $fields = ['company' => $terms['company'], 'title' => $terms['title']] + $terms['fields'] + $fields;
        }
        $fields += self::DEFAULTS;

        return compact('item', 'letter', 'fields') + ['unavailable' => false, 'estimate' => self::estimate($fields)];
    }

    /** Monetary results are in cents. Unknown production or commission leaves the total open. */
    public static function estimate(array $fields): array
    {
        $data = $fields + self::DEFAULTS;
        $rate = self::cents($data['amount'] ?? 0);
        $weeks = (int) $data['weeks'];
        $hours = (float) $data['hours'] * $weeks;
        $base = match ($data['basis']) {
            'hourly' => (int) round($rate * $hours),
            'flat_rate' => $data['flagged'] === null ? null
                : (int) round($rate * max((float) $data['flagged'], (float) $data['guarantee']) * $weeks),
            'annual', 'base_plus_commission' => $rate,
            'commission' => 0,
        };
        $commission = in_array($data['basis'], ['commission', 'base_plus_commission'], true)
            ? ($data['commission'] === null ? null : self::cents($data['commission'])) : 0;
        $gross = $base === null || $commission === null ? null : $base + $commission + self::cents($data['bonus']);
        $trips = $weeks * (int) $data['days'];
        $travel = $trips * (int) $data['minutes'] / 60;
        $commute = (int) round($trips * ((float) $data['miles'] * self::cents($data['per_mile']) + self::cents($data['parking'])));
        $adjusted = $gross === null ? null : $gross + self::cents($data['benefit_value']) - self::cents($data['expenses']) - $commute;
        $effective = $adjusted === null ? null : (int) round($adjusted / ($hours + $travel));

        return compact('base', 'commission', 'gross', 'hours', 'travel', 'commute', 'adjusted', 'effective');
    }

    public static function rows(Collection $options): array
    {
        $first = $options->first()['estimate']['adjusted'] ?? null;
        $rows = [];
        foreach ($options as $index => $option) {
            if ($option['unavailable']) {
                continue;
            }
            $fields = $option['fields'];
            $estimate = $option['estimate'];
            $letter = $option['letter'];
            $value = $estimate['adjusted'];
            $difference = $first !== null && $value !== null ? $value - $first : null;
            $amount = self::money(self::cents($fields['amount'] ?? null));
            $commission = in_array($fields['basis'], ['commission', 'base_plus_commission'], true);
            $flat = $fields['basis'] === 'flat_rate';
            $cells = [
                'Annual value' => $value === null ? null : self::money($value),
                'Vs. first option' => $difference === null ? null : ($index === 0 ? 'Baseline' : ($difference > 0 ? '+' : '').self::money($difference)),
                'Gross per year' => self::money($estimate['gross']),
                'Value per hour' => self::money($estimate['effective']),
                'Pay plan' => self::BASES[$fields['basis']],
                'Rate or base' => match ($fields['basis']) {
                    'commission' => 'No base',
                    'hourly' => $amount.' / hour',
                    'flat_rate' => $amount.' / flagged hour',
                    default => $amount.' / year',
                },
                'Flagged hours' => $flat && $fields['flagged'] !== null ? $fields['flagged'].' / week' : null,
                'Guaranteed hours' => $flat ? ($fields['guarantee'] ?: 0).' / week' : null,
                'Commission / year' => $commission ? self::money($estimate['commission']) : null,
                'Bonus / year' => self::money(self::cents($fields['bonus'])),
                'Pay details' => $fields['pay_details'] ?? null,
                'Schedule' => $fields['schedule'] ?? null,
                'Clock hours' => $fields['hours'].' / week × '.$fields['weeks'].' weeks',
                'Benefits' => $fields['benefits'] ?? null,
                'Benefit value / year' => self::money(self::cents($fields['benefit_value'])),
                'Job costs / year' => self::money(self::cents($fields['expenses'])),
                'Round trips' => $fields['days'].' / week',
                'Location' => $fields['location'] ?? null,
                'Per round trip' => $fields['days'] ? ($fields['miles'] ?: 0).' mi · '.($fields['minutes'] ?: 0).' min' : null,
                'Travel / year' => number_format($estimate['travel'], 1).' hours',
                'Commute / year' => self::money($estimate['commute']),
                'Respond by' => $letter?->state() === 'pending' ? $letter->expires_at->subSecond()->setTimezone($fields['zone'])->format('M j, Y · g:i A T') : null,
                'Start date' => isset($fields['start']) ? CarbonImmutable::parse($fields['start'])->format('M j, Y') : null,
                'Private notes' => $fields['notes'] ?? null,
            ];
            foreach ($cells as $label => $cell) {
                $rows[$label] ??= array_fill(0, $options->count(), null);
                $rows[$label][$index] = $cell;
            }
        }
        if ($options->count() < 2) {
            unset($rows['Vs. first option']);
        }

        return array_filter($rows, fn ($cells, $key) => $key === 'Annual value' || array_filter($cells, filled(...)), ARRAY_FILTER_USE_BOTH);
    }

    public static function cents(float|string|null $value): int
    {
        return (int) round((float) $value * 100);
    }

    public static function money(?int $cents): string
    {
        if ($cents === null) {
            return '—';
        }

        return ($cents < 0 ? '−' : '').'$'.number_format(abs($cents) / 100, $cents % 100 ? 2 : 0);
    }
}
