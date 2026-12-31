<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\JobListing;
use App\Support\AutomotiveDetails;
use App\Support\JobIdentity;
use App\Support\ListingFields;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class ListingImportReview
{
    public array $results = [];

    public array $drafts = [];

    public int $invalid = 0;

    public int $duplicates = 0;

    public function __construct(Employer $company, array $rows)
    {
        $fields = new ListingFields(array_column($rows, 'zip_code'));
        $keys = [];
        foreach ($rows as $number => $row) {
            $this->results[$number] = ['title' => Str::limit($row['title'] ?? 'Untitled', 150), 'status' => 'Invalid', 'issues' => []];
            if ($row === null) {
                $this->reject($number, ['Column count differs from the header. Quote cells containing commas.']);

                continue;
            }

            if (strlen($row['category'] ?? '') > 255 || strlen($row['employment_type'] ?? '') > 255) {
                $this->reject($number, ['Use the category and employment type names in the CSV guide.']);

                continue;
            }

            $input = self::normalize($row, $fields);
            $validator = Validator::make($input, $fields->rules($input), [
                'job_category_id.required' => 'Choose a current job category.',
                'employment_type_id.required' => 'Choose a current employment type.',
                'eligible_states.*.in' => 'Use two-letter US state codes separated by |.',
                'zip_code.in' => 'Use a recognized US ZIP code.',
                'link_type.enum' => 'Use apply, details or quick_apply.',
                'workplace.enum' => 'Use onsite, hybrid or remote.',
                'is_confidential.boolean' => 'Use yes or no for confidentiality.',
            ], ListingFields::attributes());
            $issues = $validator->errors()->all();
            if ($input['workplace'] === 'remote' && filled($input['zip_code'])) {
                $issues[] = 'Leave ZIP blank for remote jobs.';
            }
            if ($input['workplace'] !== 'remote' && $input['eligible_states']) {
                $issues[] = 'Eligible states are only for remote jobs.';
            }
            if ($input['link_type'] === 'onsite' && filled($input['apply_url'] ?? null)) {
                $issues[] = 'Leave the external link blank for Quick Apply.';
            }
            if ($input['link_type'] !== 'onsite' && $input['application_questions']) {
                $issues[] = 'Screening questions are only for Quick Apply.';
            }
            if ($issues) {
                $this->reject($number, array_unique($issues));

                continue;
            }

            $draft = $fields->data($validator->validated());
            $job = new JobListing($draft);
            $keys[$number] = JobIdentity::key($job, $company->name);
            $this->drafts[$number] = $draft;
            $this->results[$number]['job'] = $job;
            $this->results[$number]['category'] = $row['category'];
            $this->results[$number]['type'] = $row['employment_type'];
            $this->results[$number]['status'] = 'Ready';
        }

        if (! $keys) {
            return;
        }

        $existing = JobIdentity::existingKeys($company, $keys);

        $seen = [];
        foreach ($keys as $number => $key) {
            if ($existing->has($key) || isset($seen[$key])) {
                $this->results[$number]['status'] = 'Duplicate';
                $this->results[$number]['issues'][] = $existing->has($key)
                    ? 'This company already has a listing with this title and location.'
                    : "Matches row {$seen[$key]} in this file.";
                unset($this->drafts[$number]);
                $this->duplicates++;
            } else {
                $seen[$key] = $number;
            }
        }
    }

    private function reject(int $number, array $issues): void
    {
        $this->results[$number]['issues'] = $issues;
        $this->invalid++;
    }

    private static function normalize(array $row, ListingFields $fields): array
    {
        $code = static fn ($value) => str_replace([' ', '-'], '_', strtolower($value ?? ''));
        $row['job_category_id'] = $fields->categories->get(Str::slug($row['category'] ?? ''));
        $row['employment_type_id'] = $fields->types->get(Str::slug($row['employment_type'] ?? ''));
        $row['workplace'] = match ($type = $code($row['workplace'])) {
            'on_site' => 'onsite',
            default => $type,
        };
        $row['link_type'] = match ($method = $code($row['link_type'])) {
            'quick_apply' => 'onsite',
            default => $method,
        };
        $row['is_confidential'] = match (strtolower($row['is_confidential'] ?? 'no')) {
            '1', 'yes', 'true' => true,
            '0', 'no', 'false' => false,
            default => $row['is_confidential'],
        };
        $row['pay_basis'] = isset($row['pay_basis']) ? $code($row['pay_basis']) : null;
        $row['zip_code'] ??= null;
        $row['eligible_states'] = filled($row['eligible_states'] ?? null)
            ? array_map('trim', explode('|', strtoupper($row['eligible_states']), 52)) : null;
        $row['application_questions'] = filled($row['application_questions'] ?? null)
            ? array_map('trim', explode('|', $row['application_questions'], JobListing::MAX_QUESTIONS + 1)) : [];

        return array_replace($row, AutomotiveDetails::input($row, '|'));
    }

    public function report(): array
    {
        // No employer-supplied cells in a spreadsheet download.
        $rows = [['row', 'status', 'reason']];
        foreach ($this->results as $number => $result) {
            if ($result['issues']) {
                $rows[] = [$number, $result['status'], implode(' ', $result['issues'])];
            }
        }

        return $rows;
    }
}
