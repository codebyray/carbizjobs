<?php

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\EmployerStatus;
use App\Enums\UserStatus;
use App\Support\CompanySlug;
use App\Support\JobIdentity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['name', 'business_type', 'website', 'logo_path', 'description', 'culture', 'benefits', 'phone', 'address', 'city', 'state_code', 'zip_code'])]
class Employer extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'status' => EmployerStatus::class,
            'business_type' => BusinessType::class,
            'keep_careers_live' => 'boolean',
            'accept_general_applications' => 'boolean',
            'career_locations' => 'array',
            'career_photos' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::forceDeleted(function (self $company): void {
            if ($company->career_photos) {
                DB::afterCommit(fn () => Storage::disk('local')->deleteDirectory('career-photos/'.$company->id));
            }
        });

        static::updated(function (self $company): void {
            if ($company->wasChanged('name')) {
                $company->jobListings()->eachById(function (JobListing $job) use ($company) {
                    JobListing::whereKey($job->id)->toBase()->update([
                        'deduplication_key' => JobIdentity::key($job, $company->name),
                    ]);
                });
            }
        });

        static::creating(function (self $employer): void {
            $employer->profile_slug = CompanySlug::available($employer->name);
            $employer->slug ??= Str::limit(Str::slug($employer->name), 200, '').'-'.Str::lower(Str::ulid());
        });
    }

    private const ACCEPTING = [EmployerStatus::Active, EmployerStatus::Pending];

    public function publicUrl(): string
    {
        return route('companies.show', $this->profile_slug);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    public function followers(): HasMany
    {
        return $this->hasMany(JobAlert::class);
    }

    #[Scope]
    protected function publicCareers(Builder $query): void
    {
        $query->where('status', EmployerStatus::Active)
            ->whereHas('user', fn ($owner) => $owner->where('status', UserStatus::Active))
            ->where(fn ($visible) => $visible->where('keep_careers_live', true)->orHas('publicOpenings'));
    }

    // Lists and conversations already check owner access and preload publicOpenings.
    public function showsCareerLink(): bool
    {
        return $this->status === EmployerStatus::Active && ($this->keep_careers_live || $this->public_openings_exists);
    }

    public function publicOpenings(): HasMany
    {
        return $this->jobListings()->publiclyAttributed();
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return Str::startsWith($this->logo_path, 'demo/')
            ? asset('images/'.$this->logo_path)
            : Storage::disk('public')->url($this->logo_path);
    }

    public function openBilling(): HasOne
    {
        return $this->hasOne(PlanBilling::class)->whereNull('closed_at');
    }

    public function foundingMembership(): HasOne
    {
        return $this->hasOne(FoundingEmployer::class);
    }

    #[Scope]
    protected function withFoundingBadge(Builder $query): void
    {
        $query->withExists(['foundingMembership as is_founding' => fn ($q) => $q->where('status', 'active')]);
    }

    public function planGrants(): HasMany
    {
        return $this->hasMany(CompanySubscription::class);
    }

    public function hiringMembers(): HasMany
    {
        return $this->hasMany(HiringMember::class);
    }

    // Hiring access never grants ownership of the company, its listings or its orders.
    #[Scope]
    protected function hiringFor(Builder $query, User $viewer, bool $edit = false): void
    {
        $query->where('status', EmployerStatus::Active)->where(function ($companies) use ($viewer, $edit) {
            $companies->where('user_id', $viewer->id);
            if ($viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.view']) && (! $edit || $viewer->can('applications.own.update'))) {
                $companies->orWhere(fn ($shared) => $shared
                    ->whereHas('user', fn ($owner) => $owner->activePortalMember('employer', ...HiringMember::PERMISSIONS))
                    ->whereHas('hiringMembers', fn ($members) => $members->whereColumn('hiring_members.owner_id', 'employers.user_id')
                        ->where('user_id', $viewer->id)->whereNotNull('accepted_at')
                        ->when($edit, fn ($q) => $q->where('role', 'recruiter'))));
            }
        });
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ModerationReview::class)->whereNull('job_listing_id');
    }

    public function latestReview(): HasOne
    {
        return $this->reviews()->one()->ofMany(['id' => 'max'], fn ($query) => $query->whereNull('job_listing_id'));
    }

    public function acceptsListings(): bool
    {
        return in_array($this->status, self::ACCEPTING, true);
    }

    #[Scope]
    protected function accepting(Builder $query): void
    {
        $query->whereIn('status', self::ACCEPTING);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobListings(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_code');
    }

    public function zipCode(): BelongsTo
    {
        return $this->belongsTo(ZipCode::class, 'zip_code');
    }
}
