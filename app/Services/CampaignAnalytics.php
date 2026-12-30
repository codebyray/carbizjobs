<?php

namespace App\Services;

use App\Models\JobListing;
use App\Models\MarketingCampaign;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CampaignAnalytics
{
    public function report(int $days, ?MarketingCampaign $campaign): array
    {
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($days - 1);

        $groups = $this->groups($start->subDays($days), $start, $end, $campaign);
        $current = $groups->where('recent', 1);
        $totals = $this->summary($current);
        $previous = $this->summary($groups->where('recent', 0));
        $sources = $this->sources($current);

        $byCampaign = $current->groupBy('marketing_campaign_id');
        $byLink = $current->groupBy('campaign_link_id');
        $rows = $campaign ? $campaign->links()->latest('id')->get() : MarketingCampaign::latest('id')->get();
        $comparisons = $rows->map(function ($item) use ($campaign, $byLink, $byCampaign) {
            if ($campaign) {
                $item->setRelation('campaign', $campaign);
            }
            $visits = ($campaign ? $byLink : $byCampaign)->get($item->id, collect());

            return ['item' => $item] + $this->summary($visits);
        });
        if (! $campaign) {
            $comparisons = $comparisons->sortByDesc('visits');
        }

        return compact('days', 'start', 'end', 'campaign', 'totals', 'previous', 'sources', 'comparisons');
    }

    public function groups(CarbonImmutable $prior, CarbonImmutable $start, CarbonImmutable $end, ?MarketingCampaign $campaign = null, bool $daily = false): Collection
    {
        // Correlated lookups cap each milestone at one per account, regardless of
        // how many companies, listings or applications an account has.
        $posts = JobListing::withTrashed()->withoutSamples()
            ->join('employers', 'employers.id', '=', 'job_listings.employer_id')
            ->whereColumn('employers.user_id', 'v.user_id')
            ->whereColumn('first_published_at', '>=', 'v.registered_at')
            ->where('first_published_at', '<=', $end)
            ->selectRaw('1')->limit(1);
        $applications = DB::table('application_submissions')
            ->whereColumn('user_id', 'v.user_id')->whereColumn('created_at', '>=', 'v.registered_at')
            ->where('created_at', '<=', $end)->selectRaw('1')->limit(1);

        $visits = DB::table('marketing_visits as v')
            ->leftJoin('campaign_links as l', 'l.id', '=', 'v.campaign_link_id')
            ->whereBetween('v.created_at', [$prior, $end])
            ->when($campaign, fn ($query) => $query->where('l.marketing_campaign_id', $campaign->id))
            ->select('v.campaign_link_id', 'l.marketing_campaign_id', 'v.source', 'v.medium')
            ->selectRaw('case when v.registered_at <= ? then v.role end as role', [$end])
            ->selectRaw('case when v.created_at >= ? then 1 else 0 end as recent', [$start])
            ->selectSub($posts, 'posted')->selectSub($applications, 'applied');

        $dimensions = ['recent', 'marketing_campaign_id', 'campaign_link_id', 'source', 'medium'];
        if ($daily) {
            $visits->selectRaw('date(v.created_at) as visit_day');
            $dimensions[] = 'visit_day';
        }

        return DB::query()->fromSub($visits, 'cohort')->select($dimensions)->groupBy(...$dimensions)
            ->selectRaw("count(*) as visits, count(role) as signups,
                count(case when role = 'candidate' then 1 end) as candidates,
                count(case when role = 'employer' then 1 end) as employers,
                count(case when role = 'employer' then posted end) as posts,
                count(case when role = 'candidate' then applied end) as applications")
            ->get();
    }

    public function sources(Collection $groups): Collection
    {
        return $groups->groupBy(fn ($row) => $row->source.' / '.$row->medium)
            ->map($this->summary(...))->sortByDesc('visits');
    }

    public function summary(Collection $groups): array
    {
        $result = [];
        foreach (['visits', 'signups', 'employers', 'candidates', 'posts', 'applications'] as $column) {
            $result[$column] = (int) $groups->sum($column);
        }
        $result['rate'] = $result['visits'] ? round(100 * $result['signups'] / $result['visits'], 1) : null;

        return $result;
    }
}
