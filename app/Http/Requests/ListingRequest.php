<?php

namespace App\Http\Requests;

use App\Enums\LinkType;
use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\Department;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\ZipCode;
use App\Rules\PublicWebLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $listing = $this->route('listing');

        return $listing ? $this->user()->can('update', $listing) : PlatformSetting::option('posting') && $this->user()->can('jobs.own.create');
    }

    public function rules(): array
    {
        $remote = $this->input('workplace') === Workplace::Remote->value;
        $amount = ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/', 'numeric'];

        return [
            'employer_id' => ['required', 'integer', Rule::in($this->user()->employers()->accepting()->pluck('id'))],
            'title' => ['required', 'string', 'max:150'],
            'job_category_id' => ['required', 'integer', Rule::exists('job_categories', 'id')
                ->where('is_active', true)->whereIn('department_id', Department::where('is_active', true)->pluck('id')->all())],
            'employment_type_id' => ['required', 'integer', Rule::exists('employment_types', 'id')->where('is_active', true)],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:15000'],
            'benefits' => ['nullable', 'string', 'max:1500'],
            'is_confidential' => ['sometimes', 'boolean'],
            'workplace' => ['required', Rule::enum(Workplace::class)],
            'zip_code' => [Rule::excludeIf($remote), 'required', 'string', 'regex:/^\d{5}$/', 'exists:zip_codes,code'],
            'eligible_states' => [Rule::excludeIf(! $remote), 'nullable', 'array', 'list', 'max:51'],
            'eligible_states.*' => ['string', 'distinct', 'regex:/^[A-Z]{2}$/', 'exists:states,code'],
            'pay_basis' => ['nullable', 'required_with:minimum,maximum', Rule::enum(PayBasis::class)],
            'minimum' => $amount,
            'maximum' => [...$amount, Rule::when($this->filled('minimum'), 'gte:minimum')],
            'pay_notes' => ['nullable', 'string', 'max:255'],
            'link_type' => ['required', Rule::enum(LinkType::class)],
            'application_questions' => [Rule::excludeIf($this->input('link_type') !== LinkType::OnSite->value), 'array', 'list', 'max:'.JobListing::MAX_QUESTIONS],
            'application_questions.*' => ['nullable', 'string', 'max:200', 'distinct:ignore_case'],
            'apply_url' => [Rule::excludeIf($this->input('link_type') === LinkType::OnSite->value), 'required', 'string', new PublicWebLink],
        ];
    }

    public function attributes(): array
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

    public function listingData(): array
    {
        $data = $this->safe()->except(['employer_id', 'minimum', 'maximum']);
        $zip = isset($data['zip_code']) ? ZipCode::findOrFail($data['zip_code']) : null;

        return [
            ...$data,
            'application_questions' => array_values(array_filter($data['application_questions'] ?? [], 'filled')) ?: null,
            'zip_code' => $zip?->code,
            'city' => $zip?->city,
            'state_code' => $zip?->state_code,
            'eligible_states' => ($data['eligible_states'] ?? []) ?: null,
            'is_confidential' => $this->boolean('is_confidential'),
            'pay_min_cents' => $this->cents('minimum'),
            'pay_max_cents' => $this->cents('maximum'),
            'pay_basis' => $data['pay_basis'] ?? null,
        ];
    }

    private function cents(string $field): ?int
    {
        if (! $this->filled($field)) {
            return null;
        }

        [$dollars, $fraction] = array_pad(explode('.', $this->validated($field)), 2, '');

        return (int) $dollars * 100 + (int) str_pad($fraction, 2, '0');
    }
}
