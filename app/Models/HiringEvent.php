<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class HiringEvent extends Model
{
    public const VISIT_TYPES = ['shop_tour' => 'Shop tour', 'workplace_visit' => 'Workplace visit'];

    public const CHANNELS = [
        'link' => 'Shared link', 'email' => 'Email', 'linkedin' => 'LinkedIn', 'facebook' => 'Facebook',
        'social' => 'Other social media', 'graphic' => 'Graphic QR', 'flyer' => 'Flyer QR or URL', 'qr' => 'Standalone QR',
    ];

    public const PERMISSIONS = ['company.own.view', 'company.own.update', 'jobs.own.view'];

    protected function casts(): array
    {
        return ['accept_rsvps' => 'boolean', 'capacity' => 'integer'] + array_fill_keys(['starts_at', 'ends_at', 'registration_closes_at', 'published_at', 'cancelled_at'], 'immutable_datetime');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(JobListing::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(EventVisit::class);
    }

    // A confirmed RSVP holds its seat until the host explicitly marks a no-show.
    public function seatsUsed(): int
    {
        return $this->confirmed()->whereDoesntHave('visit', fn ($q) => $q->whereNull('checked_in_at'))->count()
            + $this->visits()->whereNotNull('walk_in_key')->count();
    }

    public function deskOpen(): bool
    {
        return $this->starts_at->subHour()->lte(now());
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(EventInvitation::class);
    }

    public function shareUrl(string $channel): string
    {
        return route('events.share', [$this->id, $channel]);
    }

    public function confirmed(): HasMany
    {
        return $this->registrations()->where('status', 'confirmed');
    }

    public function waiting(): HasMany
    {
        return $this->registrations()->where('status', 'waiting');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(EventSlot::class)->orderBy('starts_at');
    }

    public function full(): bool
    {
        return $this->capacity !== null && ($this->confirmed_count ?? $this->confirmed()->count()) >= $this->capacity;
    }

    public function visitLabel(): string
    {
        return self::VISIT_TYPES[$this->visit_type].' · '.($this->capacity === 1 ? 'One-on-one' : 'Group of up to '.number_format($this->capacity));
    }

    public function registrationLabel(): string
    {
        if ($this->registrationClosed()) {
            return $this->accept_rsvps || $this->registration_url || $this->registration_closes_at ? 'Registration closed' : 'See instructions';
        }

        if (! $this->accept_rsvps) {
            return $this->registration_url ? 'Register with employer' : 'See instructions';
        }

        return $this->full() ? 'Join waitlist' : ($this->visit_type ? 'Reserve a visit' : 'RSVP');
    }

    public function openings(): BelongsToMany
    {
        return $this->jobs()->where('job_listings.employer_id', $this->employer_id)
            ->publiclyAttributed()->forHiring()->orderBy('title');
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->where('owner_id', $user->id)->whereHas('company', fn ($company) => $company
            ->where('user_id', $user->id)->where('status', EmployerStatus::Active));
    }

    #[Scope]
    protected function publicPage(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('ends_at', '>', now())
            ->whereHas('company', fn ($company) => $company->where('status', EmployerStatus::Active)
                ->whereColumn('employers.user_id', 'hiring_events.owner_id')
                ->whereHas('user', fn ($owner) => $owner->activePortalMember('employer', 'employer.dashboard.view', ...self::PERMISSIONS)));
    }

    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->publicPage()->whereNull('cancelled_at');
    }

    public function publicUrl(): string
    {
        return route('events.show', [$this->slug, $this->id]);
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->cancelled_at => 'Cancelled',
            ! $this->published_at => 'Draft',
            $this->ends_at->lte(now()) => 'Ended',
            $this->starts_at->lte(now()) => 'In progress',
            default => 'Published',
        };
    }

    public function editable(): bool
    {
        return ! $this->published_at || (! $this->cancelled_at && $this->starts_at->isFuture() && ! $this->visits()->exists());
    }

    public function location(): string
    {
        return $this->format === 'virtual' ? 'Virtual' : $this->city.', '.$this->state_code;
    }

    public function schedule(): string
    {
        $start = $this->starts_at->setTimezone($this->timezone);
        $end = $this->ends_at->setTimezone($this->timezone);

        return $start->format('D, M j, Y · g:i A').' – '.$end->format($start->isSameDay($end) ? 'g:i A T' : 'M j, Y · g:i A T');
    }

    public function registrationClosed(): bool
    {
        return $this->cancelled_at || ($this->registration_closes_at ?? $this->starts_at)->lte(now());
    }
}
