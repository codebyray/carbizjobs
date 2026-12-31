<?php

namespace App\Services;

use App\Enums\Workplace;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\ZipCode;
use App\Support\JobIdentity;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ListingLocations
{
    public const LIMIT = 10;

    public static function rules(bool $required = false): array
    {
        return [
            'additional_zip_codes' => [$required ? 'required' : 'sometimes', 'array', 'list', 'min:1', 'max:'.(self::LIMIT - 1)],
            'additional_zip_codes.*' => ['bail', 'required', 'string', 'regex:/^[0-9]{5}$/D'],
        ];
    }

    public static function group(JobListing $job): Collection
    {
        if (! $job->location_group_id) {
            return collect([$job]);
        }

        return $job->locationListings()->where('employer_id', $job->employer_id)
            ->orderBy('id')->get(['id', 'title', 'city', 'state_code', 'zip_code', 'status', 'expires_at']);
    }

    // Call inside the posting transaction after locking the owning company.
    public static function create(Employer $company, array $data, array $additional, ?JobListing $source = null): JobListing
    {
        $members = $source ? self::group($source) : collect();
        $codes = [];
        if (! $source) {
            $codes['zip_code'] = $data['zip_code'];
        }
        foreach ($additional as $index => $code) {
            $codes["additional_zip_codes.$index"] = $code;
        }
        if ($members->count() + count($codes) > self::LIMIT) {
            throw ValidationException::withMessages(['additional_zip_codes' => 'Choose up to '.self::LIMIT.' locations in total.']);
        }

        $places = ZipCode::whereIn('code', array_values($codes))->get()->keyBy('code');
        $jobs = [];
        foreach ($codes as $field => $code) {
            $zip = $places->get($code);
            if (! $zip) {
                throw ValidationException::withMessages([$field => "ZIP code $code was not found. Check the five digits and try again."]);
            }

            $jobs[$field] = $company->jobListings()->make([
                ...$data,
                'city' => $zip->city, 'state_code' => $zip->state_code, 'zip_code' => $zip->code,
                'eligible_states' => null,
            ]);
        }

        $keys = self::checkAvailability($company, $jobs, $members);
        $group = $source?->location_group_id ?? (string) Str::uuid();
        if ($source && ! $source->location_group_id) {
            // Grouping a live job must not reset its publication or modification dates.
            $company->jobListings()->whereKey($source->id)->toBase()->update(['location_group_id' => $group]);
        }

        foreach ($jobs as $field => $job) {
            $job->deduplication_key = $keys[$field];
            $job->location_group_id = $group;
            if (! $job->save()) {
                throw ValidationException::withMessages(['additional_zip_codes' => 'Could not save all locations. No drafts were created.']);
            }
        }

        return reset($jobs);
    }

    public static function checkEdit(Employer $company, JobListing $job): void
    {
        if (! $job->location_group_id) {
            return;
        }

        if ($job->workplace === Workplace::Remote) {
            $job->location_group_id = null;
        } elseif ($job->isDirty(['title', 'city', 'state_code'])) {
            self::checkAvailability($company, ['zip_code' => $job], self::group($job)->reject(fn ($member) => $member->is($job)), $job->id);
        }
    }

    private static function checkAvailability(Employer $company, array $jobs, Collection $members, ?int $except = null): array
    {
        $cities = [];
        foreach ($members as $member) {
            $cities[JobIdentity::cityKey($member)] = true;
        }

        $keys = [];
        foreach ($jobs as $field => $job) {
            $city = JobIdentity::cityKey($job);
            $keys[$field] = JobIdentity::key($job, $company->name);
            if (isset($cities[$city])) {
                throw ValidationException::withMessages([$field => "$job->city, $job->state_code is already included. Use one ZIP code per city and state."]);
            }
            $cities[$city] = true;
        }

        $existing = JobIdentity::existingKeys($company, $keys, $except);
        foreach ($jobs as $field => $job) {
            if ($existing->has($keys[$field])) {
                throw ValidationException::withMessages([$field => "This company already has a listing with this title in $job->city, $job->state_code. Review that listing or choose a different location."]);
            }
        }

        return $keys;
    }
}
