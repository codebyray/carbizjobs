<?php

namespace App\Services;

use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PortfolioAnalytics
{
    private const COUNTS = 'count(*) as views, sum(employer) as employers, sum(photo) as photos';

    public static function candidate(User $candidate, int $days): array
    {
        $projects = PortfolioProject::select('id', 'title', 'visibility')->withExists(['moderation as held' => fn ($q) => $q->whereNotNull('hidden_at')])->where('user_id', $candidate->id)->latest('id')->get();
        $report = self::summary($days, $candidate);
        $stats = DB::table('portfolio_activity_days')->whereIn('portfolio_project_id', $projects->modelKeys())
            ->whereBetween('active_on', [$report['start']->toDateString(), $report['end']->toDateString()])
            ->select('portfolio_project_id')->selectRaw(self::COUNTS)
            ->groupBy('portfolio_project_id')->get()->keyBy('portfolio_project_id');
        $projects = $projects->sortByDesc(fn ($project) => $stats->get($project->id)?->views ?? 0);
        $shared = CandidateProfile::shared()->where('user_id', $candidate->id)->exists();

        return $report + compact('projects', 'stats', 'shared');
    }

    public static function platform(int $days): array
    {
        $report = self::summary($days);
        $shared = PortfolioProject::whereIn('user_id', CandidateProfile::shared()->select('user_id'))
            ->sharedWith(true)->selectRaw('count(*) as projects, count(distinct user_id) as creators')->first();
        $viewed = DB::table('portfolio_activity_days')
            ->whereBetween('active_on', [$report['start']->toDateString(), $report['end']->toDateString()])
            ->distinct()->count('portfolio_project_id');

        return $report + compact('shared', 'viewed');
    }

    private static function summary(int $days, ?User $candidate = null): array
    {
        $end = CarbonImmutable::today('UTC');
        $start = $end->subDays($days - 1);
        $chart = new PlatformAnalytics($days, $start);
        $dates = $chart->dates();
        $rows = DB::table('portfolio_activity_days')
            ->when($candidate, fn ($q) => $q->whereIn('portfolio_project_id',
                PortfolioProject::where('user_id', $candidate->id)->select('id')))
            ->whereBetween('active_on', [array_key_first($dates), $end->toDateString()])
            ->select('active_on', 'source')->selectRaw(self::COUNTS)->groupBy('active_on', 'source')->get();

        $metrics = [
            'views' => ['Project views', 'eye', []],
            'employers' => ['Employer views', 'building-office-2', []],
            'photos' => ['Photo enlargements', 'photo', []],
            'recruiting' => ['Recruiting views', 'briefcase', []],
        ];
        $sources = ['profile' => 0, 'record' => 0, 'application' => 0];
        foreach ($rows as $row) {
            $day = $row->active_on;
            if ($day >= $start->toDateString()) {
                $sources[$row->source] += $row->views;
            }
            foreach ($metrics as $key => $metric) {
                $value = $key === 'recruiting' ? ($row->source === 'profile' ? 0 : $row->views) : $row->$key;
                $metrics[$key][2][$day] = ($metric[2][$day] ?? 0) + $value;
            }
        }
        $series = $chart->compare(array_keys($dates), $metrics);
        $dates = array_values($dates);
        $applications = ! $candidate || $candidate->can('applications.own.view')
            ? DB::table('application_portfolio_projects as links')
                ->join('application_submissions as a', 'a.id', '=', 'links.application_submission_id')
                ->when($candidate, fn ($q) => $q->where('a.user_id', $candidate->id))
                ->whereNull('a.withdrawn_at')->where('a.created_at', '>=', $start)->where('a.created_at', '<', $end->addDay())
                ->distinct()->count('a.id')
            : null;

        return compact('days', 'start', 'end', 'dates', 'series', 'sources', 'applications');
    }
}
