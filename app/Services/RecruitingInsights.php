<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RecruitingInsights
{
    public function report(User $viewer, Employer $company, ?JobListing $listing, CarbonImmutable $start, CarbonImmutable $end, int $days): array
    {
        $visible = PipelineEntry::forTeam($viewer)->where('employer_id', $company->id)
            ->when($listing, fn ($query) => $query->where('job_listing_id', $listing->id));
        $previous = $start->subDays($days);
        $sources = array_fill_keys(['sourced', 'applied'], ['current' => 0, 'prior' => 0, 'hired' => 0]);

        // Compare entry dates only. The hired column describes today's outcome of
        // the current cohort, not hires that happened in the reporting window.
        // Linking a later application to a sourced profile preserves the original card.
        $rows = (clone $visible)->whereBetween('created_at', [$previous, $end])
            ->selectRaw("case when candidate_profile_id is not null then 'sourced' else 'applied' end as origin,
                count(case when created_at >= ? then 1 end) as added,
                count(case when created_at < ? then 1 end) as prior_count,
                count(case when created_at >= ? and stage = 'hired' then 1 end) as hired", [$start, $start, $start])
            ->groupBy('origin')->toBase()->get();
        foreach ($rows as $row) {
            $sources[$row->origin] = ['current' => (int) $row->added, 'prior' => (int) $row->prior_count, 'hired' => (int) $row->hired];
        }

        // Include older open entries. Notes and reassignments must not reset time in stage.
        $open = $visible->whereNotIn('stage', PipelineEntry::CLOSED)->where('created_at', '<=', $end)
            ->select('stage', 'created_at', 'follow_up_on')
            ->withMax(['activities as moved_at' => fn ($q) => $q->whereNotNull('stage')->where('created_at', '<=', $end)], 'created_at');
        $stages = DB::query()->fromSub($open->toBase(), 'open_entries')->groupBy('stage')
            ->selectRaw('stage, count(*) as total,
                count(case when coalesce(moved_at, created_at) <= ? then 1 end) as waiting,
                count(case when follow_up_on < ? then 1 end) as overdue', [
                $end->subDays(7), $end->setTimezone(PipelineEntry::TIMEZONE)->toDateString(),
            ])->get()->keyBy('stage');

        return compact('previous', 'sources', 'stages');
    }
}
