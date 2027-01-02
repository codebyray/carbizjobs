<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\LinkType;
use App\Models\Employer;
use App\Models\JobListing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class EmployerTrust
{
    private const MIN_APPLICANTS = 10;

    private const MIN_PERCENT = 80;

    private const WINDOWS = [24 => '24 hours', 48 => '48 hours', 168 => 'a week'];

    private function __construct(
        public ?string $memberSince,
        public ?string $verifiedOn,
        public ?string $expiresOn,
        public ?string $responseWindow,
    ) {}

    public static function forCompany(Employer $company): ?self
    {
        if ($company->status !== EmployerStatus::Active) {
            return null;
        }

        $verification = $company->currentVerification()->first(['reviewed_at', 'expires_at']);

        // Cache only the public result, including the absence of a label. Verification stays live.
        $now = CarbonImmutable::now('UTC');
        $key = 'employer-response:'.$company->id.':'.$company->user_id.':'.md5($company->name).':'.$now->toDateString();
        $response = Cache::remember($key, 900, fn () => ['window' => self::responseWindow($company, $now)]);

        return new self(
            $company->created_at?->format('M Y'),
            $verification?->reviewed_at?->format('M j, Y'),
            $verification?->expires_at?->format('M j, Y'),
            $response['window'],
        );
    }

    private static function responseWindow(Employer $company, CarbonImmutable $now): ?string
    {
        // Give every submission a full week to receive a reply, even for the fastest label.
        $end = $now->startOfDay()->subWeek();
        $jobs = JobListing::withoutSamples()->where('employer_id', $company->id)
            ->where('link_type', LinkType::OnSite)->where('is_confidential', false)->select('id');
        $receipts = DB::table('application_submissions as a')
            ->joinSub($jobs, 'j', 'j.id', '=', 'a.job_listing_id')
            ->where('a.owner_id', $company->user_id)
            ->where('a.company_name', $company->name)
            ->where('a.created_at', '>=', $end->subDays(90))->where('a.created_at', '<', $end)
            ->select(['a.user_id', 'a.created_at', 'a.invited_at', 'a.rejected_at', 'a.hired_at', 'a.withdrawn_at']);

        $eligible = 0;
        $applicants = [];
        $counts = array_fill_keys(array_keys(self::WINDOWS), 0);
        $asOf = $now->toDateTimeString();
        foreach (ApplicationMilestones::withFirstEvents($receipts)->cursor() as $row) {
            $withdrawn = $row->withdrawn_at && $row->withdrawn_at <= $asOf ? $row->withdrawn_at : null;
            $reply = ApplicationMilestones::firstResponse($row, $withdrawn ?? $asOf);
            if ($withdrawn && ! $reply) {
                continue;
            }
            $eligible++;
            if (count($applicants) < self::MIN_APPLICANTS) {
                $applicants[$row->user_id] = true;
            }
            if ($reply) {
                $seconds = strtotime($reply.' UTC') - strtotime($row->created_at.' UTC');
                foreach (array_keys(self::WINDOWS) as $hours) {
                    if ($seconds <= $hours * 3600) {
                        $counts[$hours]++;
                    }
                }
            }
        }

        if (count($applicants) >= self::MIN_APPLICANTS) {
            foreach (self::WINDOWS as $hours => $label) {
                if ($eligible * self::MIN_PERCENT <= $counts[$hours] * 100) {
                    return $label;
                }
            }
        }

        return null;
    }
}
