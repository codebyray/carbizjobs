<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'onboarding_started_at', 'onboarding_dismissed_at', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'recommendation_preferences', 'recommendation_searches', 'recruiting_deadlines'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    protected $attributes = ['status' => 'active'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'onboarding_started_at' => 'immutable_datetime',
            'onboarding_dismissed_at' => 'immutable_datetime',
            'last_login_at' => 'datetime',
            'status' => UserStatus::class,
            'moderation_version' => 'integer',
            'staff_two_factor_required' => 'boolean',
            'suspended_until' => 'datetime',
            'password' => 'hashed',
            'notification_preferences' => 'array',
            'recruiting_deadlines' => 'array',
            'recommendation_preferences' => 'encrypted:array',
            'recommendation_searches' => 'encrypted:array',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    private ?string $profilePhotoToDelete = null;

    private array $companyImagesToDelete = [];

    private array $careerDirectoriesToDelete = [];

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            Password::deleteToken($user);
            $companies = $user->employers()->withTrashed()->get(['id', 'logo_path', 'cover_path', 'career_photos']);
            $user->careerDirectoriesToDelete = $companies->filter(fn ($company) => $company->career_photos)
                ->map(fn ($company) => 'career-photos/'.$company->id)->all();
            $user->companyImagesToDelete = $companies
                ->flatMap(fn (Employer $company) => [$company->logo_path, $company->cover_path])
                ->filter(fn ($path) => $path && preg_match('~^company-(logos|covers)/[a-zA-Z0-9_-]+[.][a-zA-Z0-9]+$~D', $path))
                ->unique()->values()->all();
            $user->profilePhotoToDelete = CandidateProfile::where('user_id', $user->id)->value('photo');
        });
        static::deleted(function (User $user) {
            $portfolio = 'portfolio/'.$user->getKey();
            DB::afterCommit(fn () => Storage::disk('local')->deleteDirectory($portfolio));
            $certifications = 'certifications/'.$user->getKey();
            DB::afterCommit(fn () => Storage::disk('local')->deleteDirectory($certifications));
            $directory = 'resumes/'.$user->getKey();
            DB::afterCommit(fn () => Storage::disk('local')->deleteDirectory($directory));
            foreach ($user->careerDirectoriesToDelete as $folder) {
                DB::afterCommit(fn () => Storage::disk('local')->deleteDirectory($folder));
            }
            if ($images = $user->companyImagesToDelete) {
                DB::afterCommit(fn () => Storage::disk('public')->delete($images));
            }
            if ($photo = $user->profilePhotoToDelete) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($photo));
            }
        });

        static::updating(function (User $user) {
            // Covers Fortify's direct disable and force-replace endpoints as well as Livewire.
            if ($user->staff_two_factor_required && $user->getRawOriginal('two_factor_confirmed_at')
                && ($user->isDirty('two_factor_secret') || ! $user->two_factor_confirmed_at)) {
                abort(403);
            }
        });

        static::updated(function (User $user) {
            if ($user->wasChanged(['name', 'email', 'status'])) {
                RecruiterProfile::where('user_id', $user->id)->delete();
            }

            if ($user->wasChanged(['email', 'password'])) {
                // A password reset or email change before verification must not activate
                // an identity supplied by someone who registered another person's address.
                if (! $user->getRawOriginal('email_verified_at') && $user->hasPassword()) {
                    $user->connectedAccounts()->delete();
                }

                // The broker keys reset links by email, independently of the account ID.
                Password::deleteToken(new self(['email' => $user->getRawOriginal('email')]));
            }

            if ($user->wasChanged('moderation_version')) {
                LoginActivity::where('user_id', $user->id)->where('version', '<', $user->moderation_version)
                    ->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'Access changed']);
            }
        });
    }

    public function dashboardRoute(): string
    {
        return $this->can('admin.access') ? 'admin.dashboard' : 'dashboard';
    }

    #[Scope]
    protected function activePortalMember(Builder $query, string $role, string ...$permissions): void
    {
        $query->where('status', UserStatus::Active)->whereNotNull('email_verified_at')
            ->whereHas('roles', fn ($q) => $q->where('name', $role)->where('guard_name', 'web'));

        foreach ($permissions as $permission) {
            $match = fn ($q) => $q->where('name', $permission)->where('guard_name', 'web');
            $query->where(fn ($q) => $q->whereHas('permissions', $match)->orWhereHas('roles.permissions', $match));
        }
    }

    public function messagingPauseUntil(): ?CarbonInterface
    {
        return MessageReport::paused()->where('sender_id', $this->id)->latest('restricted_until')->first(['restricted_until'])?->restricted_until;
    }

    public function inbox(): MorphMany
    {
        return $this->notifications()->where('inbox', true)
            ->whereIn('topic', array_column(NoticeTopic::forUser($this, includeRequired: true), 'value'))->orderByDesc('id');
    }

    public function hasPassword(): bool
    {
        return filled($this->getAuthPassword());
    }

    public function usesStaffSignIn(): bool
    {
        return $this->staff_two_factor_required || $this->hasRole('admin') || $this->can('admin.access');
    }

    public function connectedAccounts(): HasMany
    {
        return $this->hasMany(ConnectedAccount::class);
    }

    public function screeningSets(): HasMany
    {
        return $this->hasMany(ScreeningSet::class);
    }

    public function jobTemplates(): HasMany
    {
        return $this->hasMany(JobTemplate::class);
    }

    public function employers(): HasMany
    {
        return $this->hasMany(Employer::class);
    }

    public function jobOrders(): HasMany
    {
        return $this->hasMany(JobOrder::class);
    }

    public function jobClicks(): HasMany
    {
        return $this->hasMany(JobClick::class);
    }

    public function jobAlerts(): HasMany
    {
        return $this->hasMany(JobAlert::class)->whereNull('employer_id');
    }

    public function savedEmployers(): HasMany
    {
        return $this->hasMany(SavedEmployer::class);
    }

    public function employerShortlists(): HasMany
    {
        return $this->hasMany(EmployerShortlist::class);
    }

    public function employerFollows(): HasMany
    {
        return $this->hasMany(JobAlert::class)->whereNotNull('employer_id');
    }

    public function careerGoals(): HasMany
    {
        return $this->hasMany(CareerGoal::class);
    }

    public function trainingRecords(): HasMany
    {
        return $this->hasMany(TrainingRecord::class);
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(CandidateCertification::class);
    }

    public function coverLetters(): HasMany
    {
        return $this->hasMany(CoverLetter::class);
    }

    public function resumeDrafts(): HasMany
    {
        return $this->hasMany(ResumeDraft::class);
    }

    public function resumes(): HasMany
    {
        return $this->hasMany(CandidateResume::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ApplicationSubmission::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function candidateShortlists(): HasMany
    {
        return $this->hasMany(CandidateShortlist::class);
    }

    public function savedCandidates(): HasMany
    {
        return $this->hasMany(SavedCandidate::class);
    }

    public function savedJobs(): HasMany
    {
        return $this->hasMany(SavedJob::class);
    }

    public function jobListings(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, Employer::class);
    }
}
