<?php

namespace App\Jobs;

use App\Models\HiringEvent;
use App\Services\EventAttendance;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class NotifyEventAttendees implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $eventId, public string $action, public ?array $ids = null) {}

    public function handle(): void
    {
        $event = HiringEvent::publicPage()->find($this->eventId);
        if (! $event || (bool) $event->cancelled_at !== ($this->action === 'cancelled')) {
            return;
        }
        $event->registrations()->where('status', '!=', 'cancelled')->eligibleFor($event)
            ->when($this->ids, fn ($q) => $q->whereKey($this->ids)->where('status', 'confirmed'))
            ->with(['user.roles.permissions', 'user.permissions'])
            ->eachById(function ($entry) use ($event) {
                EventAttendance::notify($entry->setRelation('event', $event), $this->action);
            }, 100);
    }
}
