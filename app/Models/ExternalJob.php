<?php

namespace App\Models;

use App\Enums\LinkType;
use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\Concerns\HasListingDetails;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalJob extends Model
{
    use HasFactory, HasListingDetails;

    protected function casts(): array
    {
        return [
            'workplace' => Workplace::class,
            'eligible_states' => 'array',
            'link_type' => LinkType::class,
            'pay_basis' => PayBasis::class,
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(JobSource::class, 'job_source_id');
    }

    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->whereNull('withdrawn_at')
            ->where('published_at', '<=', now())
            ->where('expires_at', '>', now())
            ->whereHas('source', fn (Builder $q) => $q->where('is_enabled', true))
            ->whereNotExists(JobListing::visible()->selectRaw('1')
                ->whereColumn('job_listings.deduplication_key', 'external_jobs.deduplication_key'));
    }
}
