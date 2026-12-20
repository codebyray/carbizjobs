<?php

namespace App\Console\Commands;

use App\Enums\NoticeTopic;
use App\Models\User;
use App\Services\AdminDigest;
use App\Services\NoticeCenter;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class SendAdminDigest extends Command
{
    protected $signature = 'admins:weekly-digest {--dry-run : Count eligible recipients without creating notifications}';

    protected $description = 'Prepare administrator digests for the last completed Monday through Sunday in UTC';

    public function handle(): int
    {
        $topic = NoticeTopic::AdminDigest;
        $digest = new AdminDigest(AdminDigest::latestWeek());
        $week = $digest->week->toDateString();
        $preview = $this->option('dry-run');
        $count = 0;
        $summary = null;

        User::permission('admin.access')->whereNotNull('email_verified_at')
            ->whereDoesntHave('notifications', fn ($q) => $q->where('topic', $topic->value)
                ->where('data->parameters->week', $week))
            ->with(['roles.permissions', 'permissions'])
            ->eachById(function (User $user) use ($digest, $week, $topic, $preview, &$count, &$summary) {
                if (! $topic->allowed($user) || (! $topic->enabled($user, 'mail') && ! $topic->enabled($user, 'inbox'))) {
                    return;
                }

                if ($preview || NoticeCenter::send($user, $topic, 'Weekly administrator digest · '.$digest->dates(),
                    $summary ??= $digest->summary(), 'admin.analytics.weekly', ['week' => $week], 'week-'.$week)) {
                    $count++;
                }
            });

        $this->info($count.($preview ? ' eligible ' : ' new ').Str::plural('digest', $count).' for the week of '.$week.'.');

        return self::SUCCESS;
    }
}
