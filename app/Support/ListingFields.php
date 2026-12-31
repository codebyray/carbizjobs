<?php

namespace App\Support;

use App\Enums\LinkType;
use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\JobListing;
use App\Models\State;
use App\Models\ZipCode;
use App\Rules\PublicWebLink;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

final class ListingFields
{
    public readonly Collection $categories;

    public readonly Collection $types;

    private readonly Collection $zips;

    private readonly Collection $states;

    // Load reference data once, whether validating a single form or an entire file.
    public function __construct(array $zipCodes = [])
    {
        $options = JobTemplateLibrary::formOptions();
        $this->categories = $options['departments']->flatMap->categories->pluck('id', 'slug');
        $this->types = $options['types']->pluck('id', 'slug');
        $this->states = State::pluck('code');
        $this->zips = ZipCode::whereIn('code', array_filter($zipCodes, fn ($code) => is_string($code) && preg_match('/^\d{5}$/D', $code)))
            ->get()->keyBy('code');
    }

    public function rules(array $input): array
    {
        $remote = ($input['workplace'] ?? null) === Workplace::Remote->value;
        $amount = ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/', 'numeric'];

        return [
            ...$this->roleRules(),
            'workplace' => ['required', Rule::enum(Workplace::class)],
            'zip_code' => [Rule::excludeIf($remote), 'required', 'string', 'regex:/^\d{5}$/', Rule::in($this->zips->keys())],
            'eligible_states' => [Rule::excludeIf(! $remote), 'nullable', 'array', 'list', 'max:51'],
            'eligible_states.*' => ['string', 'distinct', 'regex:/^[A-Z]{2}$/', Rule::in($this->states)],
            'pay_basis' => ['nullable', 'required_with:minimum,maximum', Rule::enum(PayBasis::class)],
            'minimum' => $amount,
            'maximum' => [...$amount, Rule::when(filled($input['minimum'] ?? null), 'gte:minimum')],
            'pay_notes' => ['nullable', 'string', 'max:255'],
            'link_type' => ['required', Rule::enum(LinkType::class)],
            'application_questions' => [Rule::excludeIf(($input['link_type'] ?? null) !== LinkType::OnSite->value), 'array', 'list', 'max:'.JobListing::MAX_QUESTIONS],
            'application_questions.*' => ['nullable', 'string', 'max:200', 'distinct:ignore_case'],
            'apply_url' => [Rule::excludeIf(($input['link_type'] ?? null) === LinkType::OnSite->value), 'required', 'string', new PublicWebLink],
        ];
    }

    public function roleRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'job_category_id' => ['required', 'integer', Rule::in($this->categories)],
            'employment_type_id' => ['required', 'integer', Rule::in($this->types)],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:15000'],
            'benefits' => ['nullable', 'string', 'max:1500'],
            'pay_basis' => ['nullable', Rule::enum(PayBasis::class)],
            ...AutomotiveDetails::rules(),
            'is_confidential' => ['sometimes', 'boolean'],
        ];
    }

    public static function attributes(): array
    {
        return [
            'employer_id' => 'company',
            'job_category_id' => 'job category',
            'employment_type_id' => 'employment type',
            'application_questions.*' => 'application question',
            'apply_url' => 'application or job details link',
            'zip_code' => 'ZIP code',
        ];
    }

    public function data(array $validated): array
    {
        $data = Arr::except($validated, ['employer_id', 'minimum', 'maximum']);
        $zip = isset($data['zip_code']) ? $this->zips->get($data['zip_code']) : null;

        return [
            ...$data,
            'application_questions' => array_values(array_filter($data['application_questions'] ?? [], 'filled')) ?: null,
            'zip_code' => $zip?->code,
            'city' => $zip?->city,
            'state_code' => $zip?->state_code,
            'eligible_states' => ($data['eligible_states'] ?? []) ?: null,
            'is_confidential' => (bool) ($data['is_confidential'] ?? false),
            'pay_min_cents' => self::cents($validated['minimum'] ?? null),
            'pay_max_cents' => self::cents($validated['maximum'] ?? null),
            'pay_basis' => $data['pay_basis'] ?? null,
        ];
    }

    private static function cents(mixed $amount): ?int
    {
        if (blank($amount)) {
            return null;
        }

        [$dollars, $fraction] = array_pad(explode('.', (string) $amount), 2, '');

        return (int) $dollars * 100 + (int) str_pad($fraction, 2, '0');
    }
}
