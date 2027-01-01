<?php

namespace App\Services;

use App\Models\ContentDispute;
use App\Models\ProfileReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TrustSafetyAnalytics
{
    private const CHANNELS = [
        'profile' => 'Profiles', 'project' => 'Projects', 'photo' => 'Project photos',
        'message' => 'Messages', 'job' => 'Job listings',
    ];

    public function __construct(private readonly int $days) {}

    public function report(): array
    {
        $end = CarbonImmutable::now('UTC');
        $start = $end->startOfDay()->subDays($this->days - 1);
        $prior = $start->subDays($this->days);
        $window = [$prior, $end];

        // Keep intake, completed work and the live backlog on separate clocks.
        $reports = $this->flow('profile_reports', "case when part in ('before_photo', 'after_photo') then 'photo' else part end", $window);
        foreach (['message', 'job'] as $channel) {
            foreach ($this->flow($channel.'_reports', "'$channel'", $window) as $key => $rows) {
                $reports[$key] = $reports[$key]->concat($rows);
            }
        }
        $cases = $this->flow('content_disputes', 'kind', $window, true);

        $current = $this->period($reports, $cases, $start, $end);
        $previous = $this->period($reports, $cases, $prior, $start->subSecond());
        $chart = new PlatformAnalytics($this->days, $start);
        $dates = $chart->dates();
        $daily = fn (Collection $rows) => $rows->groupBy('day')->map->sum('total')->all();
        $series = $chart->compare(array_keys($dates), [
            'received' => ['Reports received', 'flag', $daily($reports['received'])],
            'resolved' => ['Reports resolved', 'check-circle', $daily($reports['resolved'])],
            'filed' => ['Cases opened', 'scale', $daily($cases['received'])],
            'decided' => ['Cases resolved', 'clipboard-document-check', $daily($cases['resolved'])],
        ]);
        $series['received']['reverse'] = $series['filed']['reverse'] = true;

        $reasons = ProfileReport::reasons(false) + ProfileReport::PROJECT_REASONS;
        $topReasons = DB::table('profile_reports')->whereBetween('created_at', [$start, $end])
            ->whereIn('reason', array_keys($reasons))->selectRaw('reason, count(*) as total')
            ->groupBy('reason')->orderByDesc('total')->orderBy('reason')->limit(5)->pluck('total', 'reason')
            ->mapWithKeys(fn ($count, $key) => [$reasons[$key] => $count]);

        return compact('current', 'previous', 'start', 'end', 'series', 'topReasons') + [
            'days' => $this->days, 'dates' => array_values($dates),
            'channels' => self::CHANNELS, 'kinds' => ContentDispute::KINDS,
            'openReports' => $this->backlog($reports['open'], $end),
            'openCases' => $this->backlog($cases['open'], $end),
            'holds' => DB::table('profile_reports')->whereNull('reviewed_at')->whereNotNull('hidden_at')->count(),
        ];
    }

    // Only grouped counts and elapsed time leave the database. No case text or member identifiers.
    private function flow(string $table, string $source, array $window, bool $disputes = false): array
    {
        $closed = $disputes ? 'resolved_at' : 'reviewed_at';
        $seconds = DB::getDriverName() === 'sqlite'
            ? "round((julianday($closed) - julianday(created_at)) * 86400)"
            : "timestampdiff(second, created_at, $closed)";
        $base = DB::table($table)->selectRaw("$source as channel, count(*) as total")->groupBy('channel');
        $received = (clone $base)->whereBetween('created_at', $window)
            ->selectRaw('date(created_at) as day')->groupBy('day')->get();
        $resolved = (clone $base)->whereBetween($closed, $window)->whereColumn($closed, '>=', 'created_at')
            ->selectRaw("date($closed) as day, sum($seconds) as elapsed")->groupBy('day')
            ->when($disputes, fn ($q) => $q->addSelect('status')->groupBy('status'))->get();
        $open = $base->whereNull($closed)->where('created_at', '<=', $window[1])
            ->selectRaw('min(created_at) as oldest')->get();

        return compact('received', 'resolved', 'open');
    }

    private function backlog(Collection $rows, CarbonImmutable $now): array
    {
        $oldest = $rows->min('oldest');

        return [
            'count' => $rows->sum('total'),
            'age' => $oldest ? (int) CarbonImmutable::parse($oldest, 'UTC')->diffInSeconds($now) : null,
            'byChannel' => $rows->pluck('total', 'channel')->all(),
        ];
    }

    private function period(array $reports, array $cases, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $within = fn (Collection $rows) => $rows->whereBetween('day', [$from->toDateString(), $to->toDateString()]);
        $received = $within($reports['received']);
        $resolved = $within($reports['resolved']);
        $filed = $within($cases['received']);
        $decided = $within($cases['resolved']);
        $byChannel = [];
        foreach (self::CHANNELS as $channel => $label) {
            $byChannel[$channel] = $this->totals($received->where('channel', $channel), $resolved->where('channel', $channel));
        }
        $byKind = [];
        foreach (ContentDispute::KINDS as $kind => $label) {
            $rows = $decided->where('channel', $kind);
            $outcomes = $rows->groupBy('status')->map->sum('total')->all() + ['accepted' => 0, 'declined' => 0, 'closed' => 0];
            $byKind[$kind] = $this->totals($filed->where('channel', $kind), $rows) + $outcomes;
        }
        $appeals = $byKind['appeal'];

        return [
            'reports' => $this->totals($received, $resolved),
            'byChannel' => $byChannel, 'byKind' => $byKind,
            'appealRate' => LaunchAnalytics::rate($appeals['accepted'], $appeals['accepted'] + $appeals['declined']),
            'violations' => $this->violations($from, $to),
        ];
    }

    private function totals(Collection $incoming, Collection $completed): array
    {
        $resolved = $completed->sum('total');

        return [
            'received' => $incoming->sum('total'), 'resolved' => $resolved,
            'seconds' => $resolved ? (int) round($completed->sum('elapsed') / $resolved) : null,
        ];
    }

    private function violations(CarbonImmutable $from, CarbonImmutable $to): array
    {
        // A single account may have confirmed findings across both review queues.
        $content = DB::table('profile_reports as r')->join('candidate_profiles as p', 'p.id', '=', 'r.candidate_profile_id')
            ->where('r.violation_confirmed', true)->whereBetween('r.reviewed_at', [$from, $to])->select('p.user_id');
        $messages = DB::table('message_reports')->where('resolution', 'confirmed')
            ->whereBetween('reviewed_at', [$from, $to])->select('sender_id as user_id');
        $accounts = DB::query()->fromSub($content->unionAll($messages), 'findings')
            ->selectRaw('user_id, count(*) as findings')->groupBy('user_id');
        $counts = DB::query()->fromSub($accounts, 'accounts')->selectRaw('sum(findings) as total, count(user_id) as members,
            sum(case when user_id is not null and findings > 1 then 1 else 0 end) as repeats')->first();

        return ['total' => (int) $counts->total, 'members' => $counts->members, 'repeats' => (int) $counts->repeats];
    }
}
