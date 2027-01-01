<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PortfolioProject extends Model
{
    public const LIMIT = 12;

    public const APPLICATION_LIMIT = 3;

    public const AUDIENCES = ['private' => 'Only me', 'employers' => 'Approved employers', 'profile' => 'Profile audience'];

    public const PHOTOS = ['before_photo' => 'Before', 'after_photo' => 'After'];

    protected $attributes = ['visibility' => 'private', 'revision' => 1];

    protected $hidden = ['user_id', 'title', 'details', 'before_photo', 'after_photo'];

    protected function casts(): array
    {
        return ['title' => 'encrypted', 'details' => 'encrypted:array', 'revision' => 'integer'];
    }

    public function moderation(): HasOne
    {
        return $this->hasOne(ProfileReport::class)->pending();
    }

    // Call only after checking access to the containing profile. This also scopes individual photo requests.
    #[Scope]
    protected function onProfile(Builder $query, CandidateProfile $profile, bool $approvedEmployer): void
    {
        $query->where('portfolio_projects.user_id', $profile->user_id)->sharedWith($approvedEmployer);
    }

    #[Scope]
    protected function sharedWith(Builder $query, bool $approvedEmployer): void
    {
        $query->whereDoesntHave('moderation', fn ($q) => $q->whereNotNull('hidden_at'))
            ->whereIn('portfolio_projects.visibility', $approvedEmployer ? ['profile', 'employers'] : ['profile']);
    }

    // Application access never expands the project or profile audience.
    #[Scope]
    protected function readableBy(Builder $query, User $viewer): void
    {
        $query->whereIn('portfolio_projects.user_id', CandidateProfile::readableBy($viewer)->select('user_id'))
            ->sharedWith(CandidateProfile::approvedEmployer($viewer));
    }

    public static function choices(User $user, bool $lock = false): Collection
    {
        if (! $user->can('profile.own.view')) {
            return collect();
        }

        $profile = CandidateProfile::shared()->where('user_id', $user->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();

        return $profile ? self::query()->onProfile($profile, true)->latest('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get() : collect();
    }

    public function updateAudience(string $visibility): void
    {
        $this->visibility = $visibility;
        if ($visibility === 'private') {
            self::unlinkApplications(self::whereKey($this->id));
        }
        $this->revision++;
        $this->saveOrFail();
    }

    public function selectionKey(): string
    {
        return $this->id.'-'.$this->revision;
    }

    public static function unlinkApplications(Builder $projects): void
    {
        DB::table('application_portfolio_projects')->whereIn('portfolio_project_id', $projects->select('id'))->delete();
    }

    public function path(string $photo): string
    {
        return 'portfolio/'.$this->user_id.'/'.$photo.'.jpg';
    }

    public function photoFields(): array
    {
        return array_keys(array_filter($this->only(array_keys(self::PHOTOS))));
    }

    public function photoIds(): array
    {
        return array_filter([$this->before_photo, $this->after_photo]);
    }
}
