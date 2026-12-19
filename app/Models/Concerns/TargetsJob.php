<?php

namespace App\Models\Concerns;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

trait TargetsJob
{
    protected static function bootTargetsJob(): void
    {
        static::saving(function (self $record): void {
            if (isset($record->job_listing_id) === isset($record->external_job_id)) {
                throw new InvalidArgumentException('Choose exactly one direct or external listing.');
            }
        });
    }

    public function jobListing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    public function externalJob(): BelongsTo
    {
        return $this->belongsTo(ExternalJob::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
