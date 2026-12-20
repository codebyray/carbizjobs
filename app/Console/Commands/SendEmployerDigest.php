<?php

namespace App\Console\Commands;

use App\Enums\NoticeTopic;
use App\Models\User;
use App\Services\EmployerDigest;
use App\Services\NoticeCenter;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class SendEmployerDigest extends Command
{
    protected $signature = 'employers:weekly-digest {--dry-run : Count new digests without writing notifications}';

    protected $description = 'Prepare employer performance digests for the last completed Monday through Sunday in UTC';

    public function handle(): int
    {
        $week = EmployerDigest::latestWeek();
        $topic = NoticeTopic::WeeklyPerformance;
        $preview = $this->option('dry-run');
        $count = 0;
        User::role('employer')->whereNotNull('email_verified_at')->has('employers')
            ->whereDoesntHave('notifications', fn ($q) => $q->where('topic', $topic->value)
                ->where('data->parameters->week', $week->toDateString()))
            ->with(['roles.permissions', 'permissions'])
            ->eachById(function (User $user) use ($week, $topic, $preview, &$count) {
                if (! $topic->allowed($user) || (! $topic->enabled($user, 'mail') && ! $topic->enabled($user, 'inbox'))) {
                    return;
                }

                $summary = (new EmployerDigest($user, $week))->summary();
                if (! $summary) {
                    return;
                }
                $totals = $summary['totals'];
                $message = collect(['unique viewer' => $totals->viewers, 'link click' => $totals->clicks, 'new follower' => $summary['followers']])
                    ->map(fn ($number, $label) => number_format($number).' '.Str::plural($label, $number))->implode(' · ');

                if ($preview || NoticeCenter::send($user, $topic, 'Weekly performance · '.$summary['dates'], $message,
                    'employer.analytics', ['week' => $week->toDateString()], 'week-'.$week->toDateString())) {
                    $count++;
                }
            });

        $this->info($count.($preview ? ' eligible digests' : ' new digests').' for the week of '.$week->toDateString().'.');

        return self::SUCCESS;
    }
}
