<?php

namespace App\Models;

use App\Services\Feeds\FeedPolicy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class JobSource extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'settings' => 'array',
            'sync_state' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public const MAX_AGE_HOURS = 36;

    public static function provider(string $slug): self
    {
        $feed = config('job-feeds')[$slug] ?? abort(404);
        $source = self::whereSlug($slug)->first() ?? new self;
        if (! $source->exists) {
            $source->priority = $feed['driver'] === 'thejobsapi' ? 40 : 50;
        }

        return $source->forceFill(['slug' => $slug, 'name' => $feed['name'], 'attribution' => $feed['name'], 'website' => $feed['website'] ?? null]);
    }

    public function driver(): string
    {
        return config('job-feeds')[$this->slug]['driver'];
    }

    public function ready(): bool
    {
        return $this->driver() !== 'thejobsapi' || filled(config('job-feeds')[$this->slug]['token'] ?? null);
    }

    public function isAffiliate(): bool
    {
        return (bool) (config('job-feeds')[$this->slug]['affiliate'] ?? false);
    }

    public function policy(): FeedPolicy
    {
        return new FeedPolicy($this->driver(), $this->settings ?? []);
    }

    public static function liveProviders(): Collection
    {
        $slugs = array_keys(array_filter(config('job-feeds'), fn ($feed) => $feed['driver'] === 'live'));

        return $slugs ? self::whereIn('slug', $slugs)->where('is_enabled', true)->orderByDesc('priority')->get() : collect();
    }

    #[Scope]
    protected function available(Builder $query): void
    {
        $stored = array_filter(config('job-feeds'), fn ($feed) => $feed['driver'] !== 'live'
            && ($feed['driver'] !== 'thejobsapi' || filled($feed['token'] ?? null)));
        $query->where('is_enabled', true)->where(fn ($q) => $q
            ->whereNull('last_synced_at')
            ->orWhere(fn ($synced) => $synced->whereIn('slug', array_keys($stored))
                ->where('last_synced_at', '>', now()->subHours(self::MAX_AGE_HOURS))));
    }

    public function externalJobs(): HasMany
    {
        return $this->hasMany(ExternalJob::class);
    }

    public function latestImport(): HasOne
    {
        return $this->hasOne(JobImportRun::class)->latestOfMany();
    }

    public function importRuns(): HasMany
    {
        return $this->hasMany(JobImportRun::class);
    }
}
