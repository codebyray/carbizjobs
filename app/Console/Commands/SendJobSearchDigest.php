<?php

namespace App\Console\Commands;

use App\Enums\NoticeTopic;
use App\Models\User;
use App\Services\CandidateInsights;
use App\Services\NoticeCenter;
use Illuminate\Console\Command;

final class SendJobSearchDigest extends Command
{
    protected $signature = 'candidates:weekly-digest {--dry-run : Count new digests without creating notices}';

    protected $description = 'Summarize private job search progress for the last completed Monday through Sunday in Eastern time';

    public function handle(): int
    {
        $week = CandidateInsights::lastWeek();
        $key = $week->toDateString();
        $topic = NoticeTopic::JobSearchDigest;
        $preview = $this->option('dry-run');
        $count = 0;
        User::role('candidate')->whereNotNull('email_verified_at')
            ->where(fn ($q) => $q->where('notification_preferences->job_search_digest->inbox', true)
                ->orWhere('notification_preferences->job_search_digest->mail', true))
            ->whereDoesntHave('notifications', fn ($q) => $q->where('topic', $topic->value)->where('data->parameters->week', $key))
            ->with(['roles.permissions', 'permissions'])
            ->eachById(function (User $user) use ($week, $key, $topic, $preview, &$count) {
                if (! $topic->allowed($user) || (! $topic->enabled($user, 'mail') && ! $topic->enabled($user, 'inbox'))) {
                    return;
                }
                $message = CandidateInsights::summary($user, $week);
                if ($message && ($preview || NoticeCenter::send($user, $topic, 'Job search · Week of '.$week->format('M j, Y'),
                    $message, 'candidate.insights.index', ['week' => $key], 'week-'.$key))) {
                    $count++;
                }
            });

        $this->info($count.($preview ? ' eligible digests' : ' new digests').' for '.$week->format('M j, Y').'.');

        return self::SUCCESS;
    }
}
