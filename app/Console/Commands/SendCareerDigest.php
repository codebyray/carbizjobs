<?php

namespace App\Console\Commands;

use App\Enums\NoticeTopic;
use App\Models\User;
use App\Services\CareerDigest;
use App\Services\NoticeCenter;
use Illuminate\Console\Command;

final class SendCareerDigest extends Command
{
    protected $signature = 'candidates:monthly-digest {--dry-run : Count new digests without creating notices}';

    protected $description = 'Summarize private career progress for the last completed calendar month in UTC';

    public function handle(): int
    {
        $month = CareerDigest::month();
        $key = $month->toDateString();
        $topic = NoticeTopic::CareerDigest;
        $preview = $this->option('dry-run');
        $count = 0;
        User::role('candidate')->whereNotNull('email_verified_at')
            ->where(fn ($q) => $q->where('notification_preferences->career_digest->inbox', true)
                ->orWhere('notification_preferences->career_digest->mail', true))
            ->whereDoesntHave('notifications', fn ($q) => $q->where('topic', $topic->value)->where('data->context->month', $key))
            ->with(['roles.permissions', 'permissions'])
            ->eachById(function (User $user) use ($month, $key, $topic, $preview, &$count) {
                if (! $topic->allowed($user) || (! $topic->enabled($user, 'mail') && ! $topic->enabled($user, 'inbox'))) {
                    return;
                }
                $message = CareerDigest::summary($user, $month);
                if ($message && ($preview || NoticeCenter::send($user, $topic, 'Career progress · '.$month->format('F Y'),
                    $message, 'candidate.development.index', [], 'month-'.$key, ['month' => $key]))) {
                    $count++;
                }
            });

        $this->info($count.($preview ? ' eligible digests' : ' new digests').' for '.$month->format('F Y').'.');

        return self::SUCCESS;
    }
}
