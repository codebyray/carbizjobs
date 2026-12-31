<?php

namespace App\Support;

use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\JobListing;
use App\Models\State;

final class JobPosting
{
    /** Only for public, single-listing pages. Never expose the outbound URL or private employer fields. */
    public static function forListing(JobListing $job): ?array
    {
        if ($job->isSample() || blank($job->title) || blank($job->description) || blank($job->publicCompanyName())
            || ! $job->published_at || ! $job->expires_at || $job->published_at->isFuture() || $job->expires_at->lte(now())
            || (! $job->acceptsOnSite() && blank($job->apply_url))) {
            return null;
        }

        $description = collect([$job->summary, $job->description, $job->pay_notes])
            ->filter()->map(fn ($part) => '<p>'.nl2br(e($part), false).'</p>')->implode('');
        foreach (AutomotiveDetails::facts($job) as $label => $value) {
            $description .= '<p>'.e($label).' — '.e($value).'</p>';
        }

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'url' => $job->publicUrl(),
            'title' => $job->title,
            'description' => $description,
            'datePosted' => $job->published_at->toAtomString(),
            'validThrough' => $job->expires_at->toAtomString(),
            'hiringOrganization' => [
                '@type' => 'Organization',
                'name' => $job->is_confidential ? 'confidential' : $job->publicCompanyName(),
            ],
            'employmentType' => match ($job->employmentType->slug) {
                'full-time' => 'FULL_TIME',
                'part-time' => 'PART_TIME',
                'contract' => 'CONTRACTOR',
                'temporary' => 'TEMPORARY',
                'internship' => 'INTERN',
                default => 'OTHER',
            },
        ];

        if (filled($job->benefits)) {
            $data['jobBenefits'] = $job->benefits;
        }

        if ($job->workplace === Workplace::Remote) {
            $data['jobLocationType'] = 'TELECOMMUTE';
            $data['applicantLocationRequirements'] = $job->eligible_states
                ? State::whereIn('code', $job->eligible_states)->orderBy('name')->pluck('name')
                    ->map(fn ($name) => ['@type' => 'State', 'name' => $name.', US'])->all()
                : ['@type' => 'Country', 'name' => 'US'];
            if ($job->eligible_states && count($data['applicantLocationRequirements']) !== count(array_unique($job->eligible_states))) {
                return null;
            }
        } else {
            if (blank($job->city) || blank($job->state_code)) {
                return null;
            }
            $data['jobLocation'] = [
                '@type' => 'Place',
                'address' => array_filter([
                    '@type' => 'PostalAddress',
                    'addressLocality' => $job->city,
                    'addressRegion' => $job->state_code,
                    'postalCode' => $job->zip_code,
                    'addressCountry' => 'US',
                ]),
            ];
        }

        // A one-sided pay range isn't a fixed wage. Preserve it in the human-readable page only.
        if (in_array($job->pay_basis, [PayBasis::Hourly, PayBasis::Annual], true)
            && $job->pay_min_cents !== null && $job->pay_max_cents !== null) {
            $min = $job->pay_min_cents / 100;
            $max = $job->pay_max_cents / 100;
            $data['baseSalary'] = [
                '@type' => 'MonetaryAmount',
                'currency' => 'USD',
                'value' => [
                    '@type' => 'QuantitativeValue',
                    'unitText' => $job->pay_basis === PayBasis::Hourly ? 'HOUR' : 'YEAR',
                ] + ($min === $max ? ['value' => $min] : ['minValue' => $min, 'maxValue' => $max]),
            ];
        }

        return $data;
    }
}
