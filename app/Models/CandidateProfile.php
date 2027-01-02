<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

final class CandidateProfile extends Model
{
    public const VISIBILITY = ['private' => 'Private', 'employers' => 'Employers only', 'public' => 'Public'];

    public const AVAILABILITY = ['available' => 'Ready to start', 'open' => 'Open to opportunities', 'exploring' => 'Exploring options'];

    public const WORKPLACES = ['onsite' => 'On-site', 'remote' => 'Remote', 'hybrid' => 'Hybrid', 'flexible' => 'Flexible'];

    public const SECTIONS = [
        'skills' => 'Skills', 'specialties' => 'Automotive specialties', 'credentials' => 'Licenses and certifications',
        'training' => 'Education and training', 'target_roles' => 'Interested in', 'dream_job' => 'Dream job',
        'project' => 'Project highlight', 'interests' => 'Interests and hobbies',
    ];

    protected $attributes = ['visibility' => 'private', 'discoverable' => false, 'indexable' => false, 'revision' => 1];

    protected $hidden = ['experience', 'photo', 'user_id', 'school_name'];

    protected function casts(): array
    {
        return [
            'experience' => 'encrypted:array', 'school_name' => 'encrypted', 'show_school' => 'boolean',
            'opportunity_types' => 'array', 'schedule_preferences' => 'array',
            'discoverable' => 'boolean', 'accepts_contact' => 'boolean', 'indexable' => 'boolean', 'revision' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function moderation(): HasOne
    {
        return $this->hasOne(ProfileReport::class)->whereNull('portfolio_project_id')->pending();
    }

    public function portfolioProjects(): HasMany
    {
        return $this->hasMany(PortfolioProject::class, 'user_id', 'user_id');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(CandidateCertification::class, 'user_id', 'user_id');
    }

    public function jobInvitations(): HasMany
    {
        return $this->hasMany(JobInvitation::class);
    }

    public function contactRequests(): HasMany
    {
        return $this->hasMany(ContactRequest::class);
    }

    public function saves(): HasMany
    {
        return $this->hasMany(SavedCandidate::class);
    }

    #[Scope]
    protected function withBookmark(Builder $query, ?User $viewer): void
    {
        if ($viewer?->can('employer-portal')) {
            $query->withExists(['saves as is_saved' => fn ($save) => $save->where('user_id', $viewer->id)]);
        }
    }

    #[Scope]
    protected function contactableBy(Builder $query, User $viewer, bool $companyCard = false): void
    {
        if ($viewer->messagingPauseUntil()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('accepts_contact', true)->where('user_id', '!=', $viewer->id)
            ->whereDoesntHave('contactRequests', fn ($requests) => $requests->preventsContact($viewer))
            ->whereDoesntHave('jobInvitations', fn ($invitations) => $invitations->preventsContact($viewer))
            ->whereNotIn('user_id', CandidateInterest::invited()->where('owner_id', $viewer->id)->select('user_id'))
            ->unless($companyCard, fn ($profiles) => $profiles->whereDoesntHave('contactRequests', fn ($requests) => $requests
                ->where('sender_id', $viewer->id)->where('status', 'accepted')));
    }

    #[Scope]
    protected function withBadges(Builder $query, bool $employer): void
    {
        $query->with(['certifications' => fn ($certs) => $certs->badges($employer)->select('user_id', 'shared_label')]);
    }

    #[Scope]
    protected function withReviewedCredential(Builder $query, bool $employer, ?string $code = null): void
    {
        $query->whereHas('certifications', fn ($certs) => $certs->badges($employer)
            ->when($code !== null, fn ($q) => $q->where('shared_label', 'ASE '.$code)));
    }

    #[Scope]
    protected function matchingCredential(Builder $query, string $term, bool $employer): void
    {
        $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query->where(fn ($q) => $q->whereRaw("credentials LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereHas('certifications', fn ($certs) => $certs->shared($employer)
                ->whereRaw("shared_label LIKE ? ESCAPE '!'", [$pattern])));
    }

    #[Scope]
    protected function matching(Builder $query, string $search, bool $employer = false): void
    {
        // Never match hidden work history, private notes or account details.
        foreach (preg_split('/\s+/u', $search, 8, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function ($q) use ($term, $employer) {
                $q->matchingCredential($term, $employer);
                foreach (['display_name', 'headline', 'city', 'state_code', 'skills', 'practical_skills', 'training_program', 'specialties', 'target_roles', 'handle'] as $column) {
                    $value = $column === 'handle' ? ltrim($term, '@') : $term;
                    if ($value !== '') {
                        $q->orWhereRaw("$column LIKE ? ESCAPE '!'", ['%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
                    }
                }
            });
        }
    }

    public static function approvedEmployer(?User $viewer): bool
    {
        return $viewer && $viewer->hasVerifiedEmail() && $viewer->can('employer-portal')
            && $viewer->employers()->where('status', EmployerStatus::Active)->exists();
    }

    // A teammate can open a profile on a shared card without gaining directory-wide access.
    public static function readableBy(?User $viewer): Builder
    {
        if (! $viewer || ! $viewer->can(['employer-portal', 'jobs.own.view', 'applications.own.view']) || self::approvedEmployer($viewer)) {
            return self::visibleTo($viewer);
        }

        return self::query()->shared()->where(fn ($q) => $q->where('visibility', 'public')
            ->orWhereIn('id', PipelineEntry::forTeam($viewer)->select('candidate_profile_id'))
            ->orWhereIn('id', TalentPoolEntry::sharedProspects($viewer)->select('candidate_profile_id')));
    }

    public static function visibleTo(?User $viewer): Builder
    {
        return self::query()->shared()->when(! self::approvedEmployer($viewer), fn ($q) => $q->where('visibility', 'public'));
    }

    #[Scope]
    protected function shared(Builder $query): void
    {
        $query->sharingEnabled()->whereDoesntHave('moderation', fn ($q) => $q->whereNotNull('hidden_at'));
    }

    // Existing private conversations and scheduling still depend on the candidate's own consent.
    #[Scope]
    protected function sharingEnabled(Builder $query): void
    {
        $query->whereIn('visibility', ['public', 'employers'])
            ->whereHas('user', fn ($user) => $user->activePortalMember('candidate', 'candidate.dashboard.view', 'profile.own.view'));
    }

    public function canIndex(): bool
    {
        return $this->visibility === 'public' && $this->indexable;
    }

    public function url(): string
    {
        return route('candidates.show', $this->handle);
    }

    public function location(): string
    {
        return implode(', ', array_filter([$this->city, $this->state_code]));
    }

    public function initials(): string
    {
        return Str::of($this->display_name)->squish()->explode(' ')->take(2)->map(fn ($part) => Str::substr($part, 0, 1))->join('');
    }

    public function tags(string $field): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->$field)))));
    }
}
