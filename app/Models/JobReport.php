<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['report_key', 'job_listing_id', 'external_job_id', 'reason', 'details'])]
class JobReport extends Model
{
    public const REASONS = [
        'expired' => 'No longer hiring',
        'broken' => 'Broken application link',
        'misleading' => 'Misleading job details',
        'scam' => 'Suspected scam',
        'impersonation' => 'Company impersonation',
        'destination' => 'Suspicious application link',
        'payment' => 'Request for money or payment',
        'sensitive' => 'Request for sensitive information',
        'other' => 'Other concern',
    ];

    public function canConfirmViolation(User $actor): bool
    {
        $job = $this->jobListing;

        return $job && ! $job->isSample() && $job->employer && $job->employer->user_id !== $actor->id
            && $actor->can(['reports.view', 'jobs.moderate']);
    }

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function jobListing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    public function externalJob(): BelongsTo
    {
        return $this->belongsTo(ExternalJob::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'related_report_id')->whereNotNull('verified_at');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
