<?php

namespace App\Console\Commands;

use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Services\OnboardingReminders;
use Illuminate\Console\Command;

final class SendOnboardingReminders extends Command
{
    protected $signature = 'onboarding:remind {--dry-run : Count eligible reminders without creating notifications}';

    protected $description = 'Remind new candidates and employers about unfinished setup';

    public function handle(): int
    {
        $now = now('UTC')->toImmutable();
        $count = 0;
        $preview = $this->option('dry-run');
        $topic = NoticeTopic::Onboarding;

        foreach (OnboardingReminders::DAYS as $day) {
            User::where('onboarding_started_at', '>', $now->subDays($day + 1))
                ->where('onboarding_started_at', '<=', $now->subDays($day))
                ->whereNull('onboarding_dismissed_at')->whereNotNull('email_verified_at')
                ->where('status', UserStatus::Active)->where('email', 'not like', '%@carbizjobs.invalid')
                ->with(['roles.permissions', 'permissions'])->eachById(function (User $user) use ($day, $topic, $preview, &$count) {
                    if (! $topic->enabled($user, 'inbox') && ! $topic->enabled($user, 'mail')) {
                        return;
                    }
                    $next = OnboardingReminders::next($user);
                    if (! $next) {
                        return;
                    }
                    if ($preview || NoticeCenter::send($user, $topic, $next['title'], $next['message'],
                        'dashboard', [], 'onboarding-day-'.$day, ['day' => $day, 'step' => $next['step']])) {
                        $count++;
                    }
                });
        }

        $this->info($count.($preview ? ' eligible' : ' new').' onboarding reminders.');

        return self::SUCCESS;
    }
}
