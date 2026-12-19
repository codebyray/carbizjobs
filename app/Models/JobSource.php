<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobSource extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public const MAX_AGE_HOURS = 36;

    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('is_enabled', true)->where(fn ($q) => $q
            ->whereNull('last_synced_at')
            ->orWhere(fn ($synced) => $synced->whereIn('slug', array_keys(config('job-feeds')))
                ->where('last_synced_at', '>', now()->subHours(self::MAX_AGE_HOURS))));
    }

    public function externalJobs(): HasMany
    {
        return $this->hasMany(ExternalJob::class);
    }

    public function importRuns(): HasMany
    {
        return $this->hasMany(JobImportRun::class);
    }
}
