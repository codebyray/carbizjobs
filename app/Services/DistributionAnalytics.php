<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\GeneralApplication;
use App\Models\Interview;
use App\Models\JobAlert;
use App\Models\JobCampaign;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class DistributionAnalytics
{
    private const EMPTY_ROW = [
        'impressions' => 0, 'views' => 0, 'saves' => 0, 'clicks' => 0, 'starts' => 0,
        'applications' => 0, 'interviews' => 0, 'hires' => 0,
    ];

    public function __construct(
        private User $owner,
        private Employer $company,
        private ?int $listing,
        private CarbonImmutable $start,
        private CarbonImmutable $end,
    ) {}

    public function report(): array
    {
        abort_unless($this->company->user_id === $this->owner->id, 403);
        $sources = $channels = $campaigns = [];
        $totals = self::EMPTY_ROW;
        foreach ([$this->traffic(), $this->outcomes()] as $rows) {
            foreach ($rows as $row) {
                $source = $row->source ?? 'unknown';
                $sources[$source] ??= self::EMPTY_ROW;
                foreach (array_intersect_key((array) $row, self::EMPTY_ROW) as $metric => $value) {
                    $sources[$source][$metric] += (int) $value;
                    $totals[$metric] += (int) $value;
                    if ($source === 'campaign' && $row->job_campaign_id) {
                        $channels[$row->share_channel] ??= self::EMPTY_ROW;
                        $campaigns[$row->job_campaign_id] ??= self::EMPTY_ROW;
                        $channels[$row->share_channel][$metric] += (int) $value;
                        $campaigns[$row->job_campaign_id][$metric] += (int) $value;
                    }
                }
            }
        }
        $names = JobCampaign::ownedBy($this->owner)->where('employer_id', $this->company->id)
            ->whereKey(array_keys($campaigns))->pluck('name', 'id')->all();
        $campaigns = array_intersect_key($campaigns, $names);
        $audience = $this->listing ? null : $this->audience();

        return compact('totals', 'sources', 'channels', 'campaigns', 'names', 'audience');
    }

    private function positions(): Builder
    {
        return JobListing::where('employer_id', $this->company->id)
            ->when($this->listing, fn ($jobs) => $jobs->whereKey($this->listing))->select('id');
    }

    private function traffic(): iterable
    {
        return DB::table('listing_events')->whereIn('job_listing_id', $this->positions())
            ->whereBetween('created_at', [$this->start, $this->end])
            ->whereIn('event', ['impression', 'view', 'save', 'click', 'apply_start'])
            ->where(fn ($q) => $q->whereNull('job_campaign_id')
                ->orWhereIn('job_campaign_id', JobCampaign::ownedBy($this->owner)->select('id')))
            ->groupBy('source', 'job_campaign_id', 'share_channel')
            ->selectRaw("source, job_campaign_id, share_channel,
                count(case when event = 'impression' then 1 end) as impressions,
                count(case when event = 'view' then 1 end) as views,
                count(case when event = 'save' then 1 end) as saves,
                count(case when event = 'click' then 1 end) as clicks,
                count(case when event = 'apply_start' then 1 end) as starts")->get();
    }

    // Cohort by submission date. Never join on candidate identity, session, or approximate dates.
    private function outcomes(): iterable
    {
        $interview = Interview::completed()->whereColumn('application_submission_id', 'application_submissions.id')
            ->whereColumn('interviews.job_listing_id', 'application_submissions.job_listing_id')
            ->whereColumn('active_until', '>=', 'application_submissions.created_at')->where('active_until', '<=', $this->end);
        $hire = JobOffer::whereColumn('application_submission_id', 'application_submissions.id')
            ->whereColumn('job_offers.job_listing_id', 'application_submissions.job_listing_id')
            ->whereColumn('candidate_id', 'application_submissions.user_id')
            ->where('job_offers.owner_id', $this->owner->id)->where('employer_id', $this->company->id)
            ->whereNull('superseded_at')->where('status', 'accepted')
            ->whereColumn('job_offers.hired_at', '>=', 'application_submissions.created_at')->where('job_offers.hired_at', '<=', $this->end);

        $entries = ApplicationSubmission::contactable()->where('owner_id', $this->owner->id)
            ->whereIn('job_listing_id', $this->positions())
            ->whereBetween('application_submissions.created_at', [$this->start, $this->end])
            ->leftJoin('application_origins as origin', 'origin.application_submission_id', 'application_submissions.id')
            ->select('origin.source', 'origin.job_campaign_id', 'origin.share_channel')
            ->selectSub($interview->select('id')->limit(1), 'completed_round')
            ->selectSub($hire->select('id')->limit(1), 'placement');

        return DB::query()->fromSub($entries, 'entries')->groupBy('source', 'job_campaign_id', 'share_channel')
            ->selectRaw('source, job_campaign_id, share_channel, count(*) as applications,
                count(completed_round) as interviews, count(placement) as hires')->get();
    }

    private function audience(): array
    {
        $data = DB::table('distribution_days')->where('employer_id', $this->company->id)->where('owner_id', $this->owner->id)
            ->whereBetween('active_on', [$this->start->toDateString(), $this->end->toDateString()])
            ->get(['active_on', 'channel', 'total']);
        $counts = $series = [];
        for ($date = $this->start; $date <= $this->end; $date = $date->addDay()) {
            $series[$date->toDateString()] = ['label' => $date->format('M j'), 'visits' => 0, 'loads' => 0];
        }
        foreach ($data as $row) {
            $metric = isset(DistributionTraffic::ENTRIES[$row->channel]) ? 'visits' : 'loads';
            $series[$row->active_on][$metric] += $row->total;
            $counts[$row->channel] = ($counts[$row->channel] ?? 0) + $row->total;
        }
        $series = array_values($series);
        $entries = array_intersect_key($counts, DistributionTraffic::ENTRIES) + array_fill_keys(array_keys(DistributionTraffic::ENTRIES), 0);
        $layouts = ['list' => $counts['list'] ?? 0, 'cards' => $counts['cards'] ?? 0];
        $general = GeneralApplication::where('owner_id', $this->owner->id)->where('employer_id', $this->company->id)
            ->whereBetween('created_at', [$this->start, $this->end])->where('withdrawn', false);
        $applications = (clone $general)->count();
        $members = $general->receivedBy($this->owner)->community()->count();
        $follows = JobAlert::where('employer_id', $this->company->id)->whereBetween('created_at', [$this->start, $this->end])->count();

        return compact('entries', 'layouts', 'series', 'applications', 'members', 'follows');
    }
}
