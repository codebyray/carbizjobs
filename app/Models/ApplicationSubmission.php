<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ApplicationSubmission extends Model
{
    protected $hidden = ['applicant', 'owner_id'];

    protected function casts(): array
    {
        return ['applicant' => 'encrypted:array', 'reviewed_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function status(): string
    {
        return $this->withdrawn_at ? 'Withdrawn' : ($this->reviewed_at ? 'Reviewed' : 'Submitted');
    }

    // Changing a company's ownership must never transfer previously submitted contact details.
    #[Scope]
    protected function receivedBy(Builder $query, User $owner): void
    {
        $query->where('owner_id', $owner->id)->whereNull('withdrawn_at')
            ->whereHas('listing.employer', fn ($company) => $company
                ->where('user_id', $owner->id)->where('status', EmployerStatus::Active));
    }
}
