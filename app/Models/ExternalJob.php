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
            'hidden_at' => 'datetime',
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
        $query->whereNull('withdrawn_at')->whereNull('hidden_at')
            ->where('published_at', '<=', now())
            ->where('expires_at', '>', now())
            ->whereIn('external_jobs.job_source_id', JobSource::available()->select('id'))
            // A higher priority wins. Break ties by the earliest available record.
            ->whereNotExists(fn ($other) => $other->selectRaw('1')->from('external_jobs as prior')
                ->whereColumn('prior.deduplication_key', 'external_jobs.deduplication_key')
                ->join('job_sources as preferred', 'preferred.id', '=', 'prior.job_source_id')
                ->crossJoin('job_sources as current_source')
                ->whereColumn('current_source.id', 'external_jobs.job_source_id')
                ->where(fn ($rank) => $rank->whereColumn('preferred.priority', '>', 'current_source.priority')
                    ->orWhere(fn ($tie) => $tie->whereColumn('preferred.priority', 'current_source.priority')
                        ->whereColumn('prior.id', '<', 'external_jobs.id')))
                ->whereNull('prior.hidden_at')
                ->whereNull('prior.withdrawn_at')
                ->where('prior.published_at', '<=', now())->where('prior.expires_at', '>', now())
                ->whereIn('prior.job_source_id', JobSource::available()->select('id')))
            ->whereNotExists(JobListing::visible()->selectRaw('1')
                ->whereColumn('job_listings.deduplication_key', 'external_jobs.deduplication_key'));
    }
}
