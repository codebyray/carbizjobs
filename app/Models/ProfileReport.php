<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['report_key', 'candidate_profile_id', 'portfolio_project_id', 'revision', 'part', 'label', 'reason', 'details'])]
final class ProfileReport extends Model
{
    public const PROFILE_REASONS = [
        'impersonation' => 'Impersonation or fake profile',
        'credentials' => 'False credentials or qualifications',
        'experience' => 'Misrepresented work history',
        'photo' => 'Stolen profile photo',
    ];

    public const PROJECT_REASONS = [
        'stolen' => 'Stolen photo or work',
        'misrepresented' => 'Misrepresented project or results',
    ];

    public const COMMON_REASONS = [
        'privacy' => 'Exposed personal or customer information',
        'inappropriate' => 'Inappropriate or abusive content',
        'scam' => 'Spam or suspected fraud',
        'other' => 'Other concern',
    ];

    public const PARTS = ['profile' => 'Profile', 'project' => 'Project', 'before_photo' => 'Before photo', 'after_photo' => 'After photo'];

    protected $hidden = ['report_key', 'details', 'label'];

    protected function casts(): array
    {
        return ['label' => 'encrypted', 'details' => 'encrypted', 'reviewed_at' => 'datetime', 'requested_at' => 'datetime', 'submitted_at' => 'datetime', 'hidden_at' => 'datetime', 'version' => 'integer'];
    }

    public static function reasons(bool $project): array
    {
        return ($project ? self::PROJECT_REASONS : self::PROFILE_REASONS) + self::COMMON_REASONS;
    }

    #[Scope]
    protected function reviewableBy(Builder $query, User $viewer): void
    {
        $query->whereHas('profile', fn ($profile) => $profile->where('user_id', '!=', $viewer->id))
            ->whereDoesntHave('disputes', fn ($q) => $q->where('requester_id', $viewer->id));
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('reviewed_at')->whereNotNull('requested_at');
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(ContentDispute::class);
    }

    public function activeDispute(): HasOne
    {
        return $this->hasOne(ContentDispute::class)->whereNull('resolved_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ProfileModerationEvent::class)->latest('id');
    }

    public function instructions(): HasOne
    {
        return $this->hasOne(ProfileModerationEvent::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereIn('action', ['request', 'hide']));
    }

    public function subject(): CandidateProfile|PortfolioProject|null
    {
        return $this->portfolio_project_id ? $this->project : $this->profile;
    }

    public function inspectable(): bool
    {
        $item = $this->subject();

        return ! $this->reviewed_at && $item && $item->user_id === $this->profile->user_id
            && $this->profile->visibility !== 'private' && $item->visibility !== 'private';
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(PortfolioProject::class, 'portfolio_project_id');
    }
}
