<?php

namespace App\Support;

use App\Enums\Workplace;
use App\Models\Employer;
use App\Models\JobListing;

final class EmployerQuality
{
    public readonly int $score;

    public readonly array $missing;

    private function __construct(public readonly array $checks)
    {
        $this->missing = array_filter($checks, fn ($check) => ! $check['done']);
        $this->score = array_sum(array_column($checks, 'points')) - array_sum(array_column($this->missing, 'points'));
    }

    public static function listing(JobListing $job): self
    {
        return new self([
            'role' => self::check('Job details', 20, 'Add a title, job category and employment type.', 'details',
                filled($job->title) && $job->job_category_id && $job->employment_type_id),
            'location' => self::check('Location', 10, 'Choose remote work or enter a US ZIP code.', 'location',
                $job->workplace === Workplace::Remote || filled($job->zip_code)),
            'apply_url' => self::check('Application method', 10, 'Add a link or accept applications here.', 'destination', $job->acceptsOnSite() || filled($job->apply_url)),
            'pay' => self::check('Pay', 20, 'Choose a pay basis and add a positive minimum or maximum so candidates can filter by pay.', 'pay',
                $job->pay_basis && max($job->pay_min_cents, $job->pay_max_cents) > 0),
            'description' => self::text('Job description', 20, 'Describe duties, shift hours and qualifications in at least 40 words.', 'job-description', $job->description, 40),
            'summary' => self::text('Summary', 10, 'Use at least 8 words to explain the role and what makes it appealing.', 'job-summary', $job->summary, 8),
            'benefits' => self::check('Benefits', 10, 'List benefits specific to this role, such as paid training or a tool allowance.', 'job-benefits', filled($job->benefits)
                || $job->paid_training || $job->certification_reimbursement || $job->relocation_assistance
                || $job->tool_allowance || $job->uniform_allowance || $job->sign_on_bonus),
        ]);
    }

    public static function company(Employer $company): self
    {
        return new self([
            'name' => self::check('Name', 10, 'Enter the company name candidates will recognize.', 'profile', filled($company->name)),
            'business_type' => self::check('Business type', 10, 'Choose a business type for directory searches.', 'profile', filled($company->business_type)),
            'description' => self::text('About the company', 20, 'Introduce your business and customers in at least 20 words.', 'about', $company->description, 20),
            'culture' => self::check('Workplace culture', 10, 'Describe the team, training or opportunities to advance.', 'culture', filled($company->culture)),
            'benefits' => self::check('Benefits', 10, 'List the benefits your company offers.', 'benefits', filled($company->benefits)),
            'website' => self::check('Website', 10, 'Link to your company website. Changing it requires approval.', 'website', filled($company->website)),
            'logo' => self::check('Company logo', 15, 'Add a square logo to help candidates recognize your company. Logo changes require approval.', 'logo', filled($company->logo_path)),
            'cover' => self::check('Cover photo', 5, 'Show candidates your workplace with a cover photo. Photo changes require approval.', 'cover', filled($company->cover_path)),
            'location' => self::check('Location', 10, 'Enter a ZIP code to show your city and state.', 'profile-location', filled($company->zip_code)),
        ]);
    }

    private static function text(string $label, int $points, string $tip, string $anchor, ?string $value, int $words): array
    {
        $count = preg_match_all('/[\p{L}\p{N}]+(?:[’\'-][\p{L}\p{N}]+)*/u', $value ?? '');

        return self::check($label, $points, $tip, $anchor, $count >= $words) + ['words' => $words];
    }

    private static function check(string $label, int $points, string $tip, string $anchor, bool $done): array
    {
        return compact('label', 'points', 'tip', 'anchor', 'done');
    }
}
