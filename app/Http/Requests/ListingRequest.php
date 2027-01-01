<?php

namespace App\Http\Requests;

use App\Enums\Workplace;
use App\Models\PlatformSetting;
use App\Services\ListingLocations;
use App\Support\AutomotiveDetails;
use App\Support\ListingFields;
use App\Support\ScreeningQuestions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListingRequest extends FormRequest
{
    private ListingFields $fields;

    public function authorize(): bool
    {
        $listing = $this->route('listing');

        return $listing ? $this->user()->can('update', $listing) : PlatformSetting::option('posting') && $this->user()->can('jobs.own.create');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(AutomotiveDetails::input($this->all()));
        ScreeningQuestions::prepare($this);
    }

    public function rules(): array
    {
        $this->fields = new ListingFields([$this->input('zip_code')]);

        return [
            'employer_id' => ['required', 'integer', Rule::in($this->user()->employers()->accepting()->pluck('id'))],
            ...$this->fields->rules($this->all()),
            ...($this->route('listing') || $this->input('workplace') === Workplace::Remote->value
                ? ['additional_zip_codes' => ['prohibited']]
                : ListingLocations::rules()),
        ];
    }

    public function messages(): array
    {
        return ScreeningQuestions::MESSAGES;
    }

    public function attributes(): array
    {
        return ListingFields::attributes() + ['additional_zip_codes.*' => 'additional ZIP code'];
    }

    public function listingData(): array
    {
        $data = $this->fields->data($this->safe()->except(['additional_zip_codes']));
        $listing = $this->route('listing');
        if ($listing?->isSample() && $listing->acceptsOnSite() && $data['link_type'] === 'onsite') {
            // Preserve the demo URL and stored method when editing a simulated Quick Apply job.
            unset($data['link_type'], $data['apply_url']);
        }

        return $data;
    }
}
