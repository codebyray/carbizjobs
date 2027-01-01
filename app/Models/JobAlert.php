<?php

namespace App\Models;

use App\Enums\UserStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'filters', 'frequency', 'delivery_time', 'timezone', 'is_enabled'])]
class JobAlert extends Model
{
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'is_enabled' => 'boolean',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    public function startWindow(): void
    {
        $this->last_checked_at = now();
        $this->scheduleNext();
    }

    public function scheduleNext(bool $afterCheck = false): void
    {
        if (! $this->is_enabled) {
            $this->next_check_at = null;

            return;
        }

        $now = CarbonImmutable::now();
        if ($this->frequency === 'instant') {
            $this->next_check_at = $now->startOfMinute()->addMinute();

            return;
        }

        $days = $this->frequency === 'daily' ? 1 : 7;
        if (! $this->delivery_time) {
            $this->next_check_at = $afterCheck ? $now->addDays($days) : ($this->last_checked_at ?? $now)->copy()->addDays($days);

            return;
        }

        // Anchor to the local calendar so DST and slow workers don't shift the requested hour.
        $local = $now->setTimezone($this->timezone);
        $date = $local->startOfDay();
        if ($days === 7) {
            $weekday = $afterCheck ? $this->next_check_at->toImmutable()->setTimezone($this->timezone)->dayOfWeek : $local->dayOfWeek;
            $date = $date->next($weekday);
        } elseif ($afterCheck || $date->setTimeFromTimeString($this->delivery_time)->lte($local)) {
            $date = $date->addDay();
        }
        $this->next_check_at = $date->setTimeFromTimeString($this->delivery_time)->utc();
    }

    #[Scope]
    protected function dueBy(Builder $query, CarbonInterface $cutoff): void
    {
        // Indexed lookups keep a quiet board from queueing every instant search every minute.
        $published = DB::table('job_listings')->where('published_at', '<', $cutoff)->max('published_at');
        $imported = DB::table('external_jobs')->where('created_at', '<', $cutoff)->max('created_at');
        $featured = DB::table('school_job_listings')->where('featured_at', '<', $cutoff)->max('featured_at');
        $latest = max($published, $imported);
        $query->where('is_enabled', true)->whereRelation('user', 'status', UserStatus::Active)
            ->where('next_check_at', '<=', $cutoff)
            ->where(function ($due) use ($published, $latest, $featured) {
                $due->where('frequency', '!=', 'instant')->orWhereNull('last_checked_at');
                if ($featured) {
                    $due->orWhere(fn ($campus) => $campus->whereNotNull('filters->campus')->where('last_checked_at', '<=', $featured));
                }
                if ($latest) {
                    $due->orWhere(fn ($search) => $search->whereNull('employer_id')->where('last_checked_at', '<=', $latest));
                }
                if ($published) {
                    $due->orWhere(fn ($follow) => $follow->whereNotNull('employer_id')->where('last_checked_at', '<', $published));
                }
            });
    }

    #[Scope]
    protected function withPublicEmployer(Builder $query): void
    {
        $query->with(['employer' => fn ($company) => $company->publicCareers()->withCount('publicOpenings')]);
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
