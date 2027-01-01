<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class EventRegistration extends Model
{
    public function event(): BelongsTo
    {
        return $this->belongsTo(HiringEvent::class, 'hiring_event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function visit(): HasOne
    {
        return $this->hasOne(EventVisit::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(EventSlot::class);
    }

    #[Scope]
    protected function eligibleFor(Builder $query, HiringEvent $event): void
    {
        $query->eligibleForHost($event->owner_id);
    }

    #[Scope]
    protected function eligibleForHost(Builder $query, int $owner): void
    {
        $query->whereHas('user', fn ($u) => $u->activePortalMember('candidate', 'candidate.dashboard.view'))
            ->whereNotExists(ContactRequest::where('sender_id', $owner)->where('status', 'blocked')
                ->whereHas('profile', fn ($profile) => $profile->whereColumn('candidate_profiles.user_id', 'event_registrations.user_id')));
    }

    public function label(): string
    {
        return match ($this->status) {
            'confirmed' => 'Confirmed',
            'waiting' => 'Waitlisted',
            'cancelled' => 'RSVP cancelled',
        };
    }
}
