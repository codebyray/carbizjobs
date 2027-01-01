<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EventVisit extends Model
{
    protected $hidden = ['guest_name', 'guest_email', 'notes', 'walk_in_key'];

    protected function casts(): array
    {
        return ['guest_name' => 'encrypted', 'guest_email' => 'encrypted', 'notes' => 'encrypted', 'from_waitlist' => 'boolean',
            'checked_in_at' => 'immutable_datetime', 'consented_at' => 'immutable_datetime', 'interviewed_at' => 'immutable_datetime',
            'follow_up_on' => 'immutable_date', 'reminded_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(HiringEvent::class, 'hiring_event_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'event_registration_id');
    }

    #[Scope]
    protected function availableAt(Builder $query, HiringEvent $event): void
    {
        $query->where('hiring_event_id', $event->id)->where(fn ($q) => $q->whereNotNull('walk_in_key')
            ->orWhereHas('registration', fn ($r) => $r->where('hiring_event_id', $event->id)->where('status', 'confirmed')->eligibleFor($event)));
    }

    #[Scope]
    protected function outstanding(Builder $query): void
    {
        $query->whereNotNull('follow_up_on')->whereNull('completed_at')->whereNotNull('checked_in_at');
    }

    #[Scope]
    protected function interviewQueue(Builder $query): void
    {
        $query->whereNotNull('checked_in_at')->where(fn ($q) => $q->whereIn('interview', ['queued', 'interviewing'])
            ->orWhere(fn ($booked) => $booked->whereNull('interview')->whereHas('registration', fn ($r) => $r->whereNotNull('slot_id'))));
    }

    public function interviewLabel(): string
    {
        return match ($this->interview) {
            'queued' => 'Waiting for interview',
            'interviewing' => 'In progress',
            null => $this->registration?->slot_id ? 'Booked' : 'Not recorded',
            default => ucfirst($this->interview),
        };
    }

    public function name(): string
    {
        return $this->guest_name ?? $this->registration->user->name;
    }

    public function canUndo(): bool
    {
        return ! ($this->pipeline_entry_id || $this->interview || $this->notes || $this->follow_up_on);
    }
}
