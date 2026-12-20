<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['report_key', 'job_listing_id', 'external_job_id', 'reason', 'details'])]
class JobReport extends Model
{
    public const REASONS = [
        'expired' => 'No longer hiring',
        'broken' => 'Broken application link',
        'misleading' => 'Misleading job details',
        'scam' => 'Suspected scam',
        'other' => 'Other concern',
    ];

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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
