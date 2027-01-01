<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

final class TradeSchool extends Model
{
    public const PERMISSIONS = ['company.own.view', 'company.own.update'];

    public const FORMATS = ['On campus', 'Hybrid', 'Online'];

    protected $hidden = ['evidence', 'feedback'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    #[Scope]
    protected function verified(Builder $query): void
    {
        $query->where('status', 'verified')->whereHas('company', fn ($company) => $company
            ->where('status', EmployerStatus::Active)->whereColumn('employers.user_id', 'trade_schools.owner_id')
            ->whereColumn('employers.name', 'trade_schools.name')
            ->whereHas('user', fn ($user) => $user->activePortalMember('employer', 'employer.dashboard.view', ...self::PERMISSIONS)));
    }

    public function publicUrl(): string
    {
        return route('schools.show', [Str::slug($this->name) ?: 'school', $this->id]);
    }

    public function programs(): HasMany
    {
        return $this->hasMany(SchoolProgram::class)->orderBy('name');
    }

    public function partnerships(): HasMany
    {
        return $this->hasMany(SchoolPartnership::class);
    }

    public function sourceIds(): array
    {
        return $this->partnerships()->eligible()->where('status', 'accepted')->pluck('employer_id')->push($this->employer_id)->all();
    }

    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(JobListing::class, 'school_job_listings')
            ->withPivot('school_program_id', 'featured_at')
            ->whereColumn('job_listings.employer_id', 'school_job_listings.employer_id');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(HiringEvent::class, 'school_hiring_events')
            ->whereColumn('hiring_events.employer_id', 'school_hiring_events.employer_id');
    }
}
