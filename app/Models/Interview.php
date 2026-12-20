<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Interview extends Model
{
    public const FORMATS = ['video' => 'Video call', 'phone' => 'Phone call', 'onsite' => 'In person'];

    public const DURATIONS = [15, 30, 45, 60, 90, 120];

    protected $attributes = ['status' => 'proposed', 'revision' => 1];

    protected $hidden = ['location'];

    protected function casts(): array
    {
        return [
            'location' => 'encrypted', 'slots' => 'array', 'starts_at' => 'immutable_datetime',
            'active_until' => 'immutable_datetime', 'duration' => 'integer', 'revision' => 'integer',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class, 'contact_request_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $contacts = ContactRequest::conversationsFor($viewer)
            ->whereExists(fn ($jobs) => $jobs->selectRaw('1')->from('job_listings')->whereNull('job_listings.deleted_at')
                ->whereColumn('job_listings.id', 'interviews.job_listing_id')
                ->whereColumn('job_listings.employer_id', 'contact_requests.employer_id'));
        if (! $viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.view'])) {
            $contacts->where('sender_id', '!=', $viewer->id);
        }
        if (! $viewer->can(['candidate-portal', 'profile.own.view', 'applications.own.view'])) {
            $contacts->where('sender_id', $viewer->id);
        }
        $query->whereIn('contact_request_id', $contacts->select('id'));
    }

    public function canChange(): bool
    {
        return ($this->starts_at ?? $this->active_until)->isFuture() && $this->active_until->isFuture();
    }

    public function availableSlots(): array
    {
        if ($this->status !== 'proposed' || ! $this->canChange()) {
            return [];
        }

        return array_filter(array_map(fn ($slot) => CarbonImmutable::parse($slot, 'UTC'), $this->slots),
            fn ($time) => $time->isFuture());
    }

    public function label(): string
    {
        if (in_array($this->status, ['cancelled', 'declined'], true)) {
            return ucfirst($this->status);
        }
        if (! $this->active_until->isFuture()) {
            return $this->starts_at ? 'Past interview' : 'Expired';
        }
        if ($this->starts_at && ! $this->canChange()) {
            return 'In progress';
        }
        if ($this->status === 'requested') {
            return 'New times requested';
        }

        return $this->availableSlots() ? ($this->starts_at ? 'New times offered' : 'Awaiting confirmation') : 'Confirmed';
    }
}
