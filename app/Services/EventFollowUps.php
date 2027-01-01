<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\EventVisit;
use App\Models\HiringEvent;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class EventFollowUps
{
    public static function run(bool $preview): int
    {
        $local = now(PipelineEntry::TIMEZONE);
        $today = ($local->hour < 9 ? $local->subDay() : $local)->toDateString();
        $due = EventVisit::outstanding()->whereNull('reminded_at')->where('follow_up_on', '<=', $today)
            ->whereHas('event', fn ($q) => $q->whereNotNull('published_at')->whereNull('cancelled_at'));
        $count = 0;
        $due->clone()->select('id', 'hiring_event_id')->eachById(function ($item) use ($due, $preview, &$count) {
            $count += DB::transaction(function () use ($item, $due, $preview) {
                $event = HiringEvent::with('company.user')->whereNotNull('published_at')->whereNull('cancelled_at')
                    ->lockForUpdate()->find($item->hiring_event_id);
                $owner = $event?->company?->user;
                if (! $owner || ! HiringEvent::ownedBy($owner)->whereKey($event)->exists()
                    || ! User::activePortalMember('employer', 'employer.dashboard.view', ...HiringEvent::PERMISSIONS)->whereKey($owner)->exists()) {
                    return 0;
                }
                $visit = $due->clone()->availableAt($event)->lockForUpdate()->find($item->id);
                if (! $visit) {
                    return 0;
                }
                $topic = NoticeTopic::EventReminders;
                if ($preview) {
                    return (int) ($topic->enabled($owner, 'inbox') || $topic->enabled($owner, 'mail'));
                }

                $visit->reminded_at = now();
                $visit->save();
                $date = $visit->follow_up_on->toDateString();

                return (int) NoticeCenter::send($owner, $topic, 'Hiring event follow-up due',
                    'Review your attendee follow-up for '.$event->title.'.', 'employer.events.visit',
                    ['id' => $event->id, 'visit' => $visit->id], "event-follow-{$visit->id}-{$visit->revision}",
                    ['event' => $event->id, 'visit' => $visit->id, 'date' => $date]);
            }, 3);
        }, 100);

        return $count;
    }

    public static function current(User $owner, array $context): bool
    {
        $event = HiringEvent::ownedBy($owner)->whereNotNull('published_at')->whereNull('cancelled_at')->find($context['event']);

        return $event && EventVisit::availableAt($event)->outstanding()->whereKey($context['visit'])
            ->whereNotNull('reminded_at')->where('follow_up_on', $context['date'])->exists();
    }
}
