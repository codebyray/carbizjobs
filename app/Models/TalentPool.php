<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

final class TalentPool extends Model
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TalentPoolEntry::class);
    }

    #[Scope]
    protected function forCompany(Builder $query, Employer $company): void
    {
        $query->where('employer_id', $company->id)->where('owner_id', $company->user_id);
    }

    #[Scope]
    protected function forTeam(Builder $query, User $viewer, bool $edit = false): void
    {
        $query->whereHas('company', fn ($q) => $q->hiringFor($viewer, $edit)
            ->whereColumn('employers.user_id', 'talent_pools.owner_id'));
    }

    public static function destinations(User $viewer): Collection
    {
        if (! $viewer->can(['jobs.own.view', 'applications.own.view', 'applications.own.update'])) {
            return collect();
        }

        return once(function () use ($viewer) {
            $teams = Employer::hiringFor($viewer, true)->orderBy('name')->get(['id', 'name'])->keyBy('id');
            $pools = self::query()->forTeam($viewer, true)->orderBy('name')->get(['id', 'employer_id', 'name'])->groupBy('employer_id');

            return $teams->map(fn ($company) => ['name' => $company->name, 'pools' => $pools->get($company->id, collect())]);
        });
    }
}
