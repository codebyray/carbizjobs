<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\EventRegistration;
use App\Models\HiringEvent;
use App\Models\User;

final class EventReminders
{
    public function run(bool $preview): int
    {
        $count = 0;
        $now = now()->toImmutable();
        // Allow a missed scheduler tick without sending stale reminders on recovery.
        foreach ([24 => 60, 1 => 15] as $hours => $minutes) {
            $until = $now->addHours($hours);
            HiringEvent::visible()->whereBetween('starts_at', [$until->subMinutes($minutes), $until])
                ->with(['company.user.roles.permissions', 'company.user.permissions'])
                ->eachById(function (HiringEvent $event) use (&$count, $hours, $preview) {
                    if ($hours === 24) {
                        $count += $this->remind($event, $event->company->user, $hours, $preview);
                    }
                    $event->confirmed()->eligibleFor($event)->doesntHave('visit')->with(['user.roles.permissions', 'user.permissions', 'slot'])
                        ->eachById(function (EventRegistration $entry) use (&$count, $event, $hours, $preview) {
                            $count += $this->remind($event, $entry->user, $hours, $preview, $entry);
                        }, 100);
                }, 50);
        }

        return $count + EventFollowUps::run($preview);
    }

    private function remind(HiringEvent $event, User $user, int $hours, bool $preview, ?EventRegistration $entry = null): bool
    {
        $topic = NoticeTopic::EventReminders;
        $key = "event-{$event->id}-{$event->starts_at->timestamp}-{$hours}h";
        if ($preview) {
            return $topic->allowed($user) && ($topic->enabled($user, 'inbox') || $topic->enabled($user, 'mail'))
                && ! $user->notifications()->where('event_key', NoticeCenter::eventKey($user, $topic, $key))->exists();
        }

        $activity = $event->visit_type ? HiringEvent::VISIT_TYPES[$event->visit_type] : 'Hiring event';
        $title = $activity.($hours === 24 ? ' in 24 hours' : ' starts soon');
        $message = $event->title.' · '.$event->schedule();
        if ($entry?->slot) {
            $message .= ' · Your interview: '.$entry->slot->label($event->timezone);
        }

        return NoticeCenter::send($user, $topic, $title, $message,
            $entry ? 'candidate.events.show' : 'employer.events.show', ['id' => $event->id], $key,
            ['event' => $event->id, 'revision' => $event->revision, 'entry' => $entry?->id, 'version' => $entry?->version, 'hours' => $hours]);
    }

    public static function current(User $user, array $context, bool $forDelivery): bool
    {
        if (isset($context['visit'])) {
            return EventFollowUps::current($user, $context);
        }

        $event = HiringEvent::visible()->where('revision', $context['revision'])
            ->when($forDelivery, fn ($q) => $q->where('starts_at', '>', now()->addHours($context['hours'] === 24 ? 1 : 0)))
            ->find($context['event']);
        if (! $event) {
            return false;
        }
        if (! $context['entry']) {
            return $event->owner_id === $user->id;
        }

        return $event->confirmed()->eligibleFor($event)->whereKey($context['entry'])
            ->where('user_id', $user->id)->where('version', $context['version'])->exists();
    }
}
