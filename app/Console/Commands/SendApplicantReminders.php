<?php

namespace App\Console\Commands;

use App\Enums\NoticeTopic;
use App\Models\User;
use App\Services\ApplicantReminders;
use App\Services\NoticeCenter;
use Illuminate\Console\Command;

final class SendApplicantReminders extends Command
{
    protected $signature = 'recruiting:remind-applicants
        {--weekly : Summarize outstanding applications instead of checking daily deadlines}
        {--dry-run : Count new notices without creating or sending them}';

    protected $description = 'Remind employers about outstanding Quick Apply applications';

    public function handle(ApplicantReminders $reminders): int
    {
        $weekly = $this->option('weekly');
        $preview = $this->option('dry-run');
        $topics = $weekly ? [NoticeTopic::RecruitingDigest] : [NoticeTopic::ApplicantReminder, NoticeTopic::RecruitingEscalation];
        $count = 0;

        User::role('employer')->whereNotNull('email_verified_at')
            ->where(function ($query) use ($topics) {
                foreach ($topics as $topic) {
                    $query->orWhere("notification_preferences->{$topic->value}->inbox", true)
                        ->orWhere("notification_preferences->{$topic->value}->mail", true);
                }
            })
            ->with(['roles.permissions', 'permissions'])
            ->eachById(function (User $user) use ($weekly, $topics, $reminders, $preview, &$count) {
                if (! $topics[0]->allowed($user)) {
                    return;
                }

                $pending = [];
                foreach ($weekly ? $reminders->weekly($user) : $reminders->daily($user) as $notice) {
                    $topic = $notice['topic'];
                    if ($topic->enabled($user, 'inbox') || $topic->enabled($user, 'mail')) {
                        $pending[NoticeCenter::eventKey($user, $topic, $notice['event'])] = $notice;
                    }
                }

                foreach (array_chunk($pending, 300, true) as $batch) {
                    $existing = $user->notifications()->whereIn('event_key', array_keys($batch))->pluck('event_key');
                    foreach (array_diff_key($batch, array_flip($existing->all())) as $notice) {
                        if ($preview || NoticeCenter::send($user, ...$notice)) {
                            $count++;
                        }
                    }
                }
            });

        $this->info($count.($preview ? ' eligible' : ' new').' recruiting notices.');

        return self::SUCCESS;
    }
}
