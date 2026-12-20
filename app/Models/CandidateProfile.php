<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

    protected $hidden = ['experience', 'photo', 'user_id'];

    protected function casts(): array
    {
        return ['experience' => 'encrypted:array', 'discoverable' => 'boolean', 'accepts_contact' => 'boolean', 'indexable' => 'boolean', 'revision' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
    protected function matching(Builder $query, string $search): void
    {
        // Never match hidden work history, private notes or account details.
        foreach (preg_split('/\s+/u', $search, 8, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function ($q) use ($term) {
                foreach (['display_name', 'headline', 'city', 'state_code', 'skills', 'specialties', 'target_roles', 'credentials', 'handle'] as $column) {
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

    public static function visibleTo(?User $viewer): Builder
    {
        return self::whereIn('visibility', self::approvedEmployer($viewer) ? ['public', 'employers'] : ['public'])
            ->whereHas('user', fn (Builder $user) => $user->where('status', UserStatus::Active)
                ->whereNotNull('email_verified_at')
                ->whereHas('roles', fn ($role) => $role->where('name', 'candidate')->where('guard_name', 'web'))
                ->where(fn ($user) => self::hasAccess($user, 'candidate.dashboard.view'))
                ->where(fn ($user) => self::hasAccess($user, 'profile.own.view')));
    }

    private static function hasAccess(Builder $user, string $name): void
    {
        $match = fn ($q) => $q->where('name', $name)->where('guard_name', 'web');
        $user->whereHas('permissions', $match)->orWhereHas('roles.permissions', $match);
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
