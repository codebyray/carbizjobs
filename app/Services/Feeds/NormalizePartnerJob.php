<?php

namespace App\Services\Feeds;

use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\State;
use App\Models\ZipCode;
use App\Rules\PublicWebLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class NormalizePartnerJob
{
    private array $categories;

    private array $types;

    private array $states;

    public function __construct()
    {
        $this->categories = JobCategory::where('is_active', true)->whereHas('department', fn ($q) => $q->where('is_active', true))
            ->pluck('id', 'slug')->all();
        $this->types = EmploymentType::where('is_active', true)->pluck('id', 'slug')->all();
        $this->states = State::pluck('code')->all();
    }

    public function normalize(array $row, array $hosts, FeedPolicy $policy): ?array
    {
        if (! isset($row['country'], $row['industry'])) {
            throw new FeedException('Each job must specify its country and industry.');
        }
        if ($row['country'] !== 'US' || $row['industry'] !== 'automotive') {
            return null;
        }

        if (! isset($row['category']) && $policy->driver !== 'thejobsapi') {
            throw new FeedException('Partner jobs require a category.');
        }
        if (is_string($row['title'] ?? null) && is_string($row['company'] ?? null)) {
            if (! $policy->allows($row['title'], $row['company'])) {
                return null;
            }
            $row['category'] = $policy->category($row['title'], $row['category'] ?? null);
        }

        $remote = ($row['workplace'] ?? 'onsite') === 'remote';
        $date = ['required', 'string', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s\Z'];
        $validator = Validator::make($row, [
            'id' => ['required', 'string', 'max:180', 'regex:/^[A-Za-z0-9._:-]+$/D'],
            'title' => ['required', 'string', 'max:200'],
            'company' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', Rule::in(array_keys($this->categories))],
            'employment_type' => ['required', 'string', Rule::in(array_keys($this->types))],
            'summary' => ['nullable', 'string', 'max:1500'],
            'url' => ['required', 'string', 'starts_with:https://', new PublicWebLink],
            'published_at' => $date, 'expires_at' => $date,
            'workplace' => ['sometimes', Rule::enum(Workplace::class)],
            'city' => [Rule::requiredIf(! $remote), 'nullable', 'string', 'max:100'],
            'state' => [Rule::requiredIf(! $remote), 'nullable', Rule::in($this->states)],
            'zip' => [Rule::prohibitedIf($remote), 'nullable', 'string', 'regex:/^\d{5}$/D'],
            'eligible_states' => [Rule::prohibitedIf(! $remote), 'nullable', 'array', 'list', 'max:51'],
            'eligible_states.*' => ['string', 'distinct', Rule::in($this->states)],
            'pay_basis' => ['nullable', 'required_with:pay_min_cents,pay_max_cents', Rule::enum(PayBasis::class)],
            'pay_min_cents' => ['nullable', 'integer', 'between:0,4294967295'],
            'pay_max_cents' => ['nullable', 'integer', 'between:0,4294967295'],
        ]);

        if ($validator->fails()) {
            throw new FeedException('Invalid feed field: '.$validator->errors()->keys()[0].'.');
        }
        if (! in_array(strtolower(parse_url($row['url'], PHP_URL_HOST)), $hosts, true)) {
            throw new FeedException('Job destination is outside the configured partner hosts.');
        }

        $start = CarbonImmutable::parse($row['published_at'])->utc();
        $end = CarbonImmutable::parse($row['expires_at'])->utc();
        if ($days = $policy->values['lifetime_days']) {
            $end = $end->min($start->addDays($days));
        }
        if ($start->gt(now()) || $end->lte(now())) {
            return null;
        }
        $zip = $row['zip'] ?? null;
        if ($zip && ! ZipCode::whereKey($zip)->where('state_code', $row['state'])->exists()) {
            throw new FeedException('ZIP code and state do not match.');
        }
        if (($row['pay_min_cents'] ?? 0) > ($row['pay_max_cents'] ?? PHP_INT_MAX)) {
            throw new FeedException('Invalid pay range.');
        }

        return [
            'external_id' => $row['id'],
            'title' => trim($row['title']),
            'company_name' => trim($row['company']),
            'job_category_id' => $this->categories[$row['category']],
            'employment_type_id' => $this->types[$row['employment_type']],
            'summary' => filled($row['summary'] ?? null) ? trim(strip_tags($row['summary'])) : null,
            'source_url' => $row['url'], 'apply_url' => $row['url'], 'link_type' => 'details',
            'published_at' => $start, 'expires_at' => $end,
            'workplace' => $row['workplace'] ?? 'onsite',
            'city' => $remote ? null : trim($row['city']),
            'state_code' => $remote ? null : $row['state'],
            'zip_code' => $zip, 'eligible_states' => ($row['eligible_states'] ?? []) ?: null,
            'pay_basis' => $row['pay_basis'] ?? null,
            'pay_min_cents' => $row['pay_min_cents'] ?? null, 'pay_max_cents' => $row['pay_max_cents'] ?? null,
        ];
    }
}
