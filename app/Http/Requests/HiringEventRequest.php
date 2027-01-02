<?php

namespace App\Http\Requests;

use App\Models\HiringEvent;
use App\Models\ZipCode;
use App\Rules\PublicWebLink;
use App\Services\InterviewTimes;
use App\Support\UsTimeZones;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class HiringEventRequest extends FormRequest
{
    public function rules(): array
    {
        $visit = $this->filled('visit_type');

        return [
            'visit_type' => ['nullable', 'string', Rule::in(array_keys(HiringEvent::VISIT_TYPES))],
            'visitor_requirements' => $visit ? 'required|string|max:1000' : 'prohibited',
            'revision' => $this->isMethod('put') ? 'required|integer|min:1' : 'prohibited',
            'title' => 'required|string|max:120',
            'description' => 'required|string|max:5000',
            'instructions' => 'required|string|max:1500',
            'format' => $visit ? 'required|in:in_person' : 'required|in:in_person,virtual',
            'venue' => 'exclude_unless:format,in_person|required|string|max:120',
            'address' => 'exclude_unless:format,in_person|required|string|max:180',
            'zip_code' => 'exclude_unless:format,in_person|required|string|regex:/^[0-9]{5}$/D',
            'timezone' => ['required', 'string', Rule::in(array_keys(UsTimeZones::options()))],
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\TH:i',
            'registration_closes_at' => 'nullable|date_format:Y-m-d\TH:i',
            'capacity' => [$visit ? 'required' : 'nullable', 'integer', $visit && $this->boolean('group') ? 'min:2' : 'min:1', 'max:100000'],
            'registration' => $visit ? 'required|in:native' : 'sometimes|in:native,external,instructions',
            'registration_url' => ['exclude_unless:registration,external', 'required_if:registration,external', 'nullable', 'string', 'max:2048', 'url:https', new PublicWebLink],
            'jobs' => 'sometimes|array|list|max:50',
            'jobs.*' => 'required|integer|min:1|distinct',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('visit_type') && $this->has('group') && ! $this->boolean('group')) {
            $this->merge(['capacity' => 1]);
        }
        $this->mergeIfMissing(['registration' => $this->filled('registration_url') ? 'external' : 'native']);
    }

    public function details(): array
    {
        $data = $this->safe()->except(['revision', 'jobs', 'registration']);
        $data['accept_rsvps'] = $this->input('registration') === 'native';
        foreach (['starts_at', 'ends_at', 'registration_closes_at'] as $field) {
            if (empty($data[$field])) {
                $data[$field] = null;

                continue;
            }
            $data[$field] = InterviewTimes::unambiguous($data[$field], $data['timezone']);
            if (! $data[$field]) {
                throw ValidationException::withMessages([$field => 'Choose a time outside the daylight saving change.']);
            }
        }
        if (! $data['starts_at']->isFuture()) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a start time in the future.']);
        }
        if ($data['ends_at']->lte($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => 'The event must end after it starts.']);
        }
        if ($data['registration_closes_at']?->gt($data['starts_at'])) {
            throw ValidationException::withMessages(['registration_closes_at' => 'Registration must close by the start of the event.']);
        }
        $zip = null;
        if ($data['format'] === 'in_person') {
            $zip = ZipCode::where('code', $data['zip_code'])->first();
            if (! $zip) {
                throw ValidationException::withMessages(['zip_code' => 'Enter a valid US ZIP code for the venue.']);
            }
        }

        return $data + ['visit_type' => null, 'visitor_requirements' => null, 'venue' => null, 'address' => null, 'zip_code' => null, 'city' => $zip?->city,
            'state_code' => $zip?->state_code, 'capacity' => null, 'registration_url' => null];
    }
}
