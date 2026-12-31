<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class EmployerFeed extends Model
{
    public const PERMISSIONS = ['jobs.own.view', 'jobs.own.create', 'jobs.own.update', 'jobs.own.submit', 'jobs.own.unpublish'];

    protected $attributes = ['status' => 'pending', 'revision' => 1];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'last_success_at' => 'datetime', 'failing_since' => 'datetime', 'revision' => 'integer'];
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(EmployerFeedRun::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    public function eligible(): bool
    {
        $owner = $this->employer?->user;

        return $owner && $this->employer->status === EmployerStatus::Active && $owner->hasVerifiedEmail()
            && $owner->can('employer-portal') && $owner->can(self::PERMISSIONS);
    }
}
