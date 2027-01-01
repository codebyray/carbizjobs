<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class SkillEndorsement extends Model
{
    public const AUDIENCES = ['private' => 'Only me', 'employers' => 'Approved employers', 'profile' => 'Profile audience'];

    public const BASES = [
        'work' => 'Worked together',
        'supervision' => 'Supervised their work',
        'training' => 'Provided hands-on training',
        'assessment' => 'Observed a practical assessment',
    ];

    protected $attributes = ['status' => 'pending', 'visibility' => 'private'];

    public function disputes(): HasMany
    {
        return $this->hasMany(ContentDispute::class);
    }

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class, 'contact_request_id');
    }

    // Keep only a stable comparison key. Always display wording from the current profile.
    public static function keyFor(string $skill): string
    {
        return hash('sha256', Str::lower(Str::squish($skill)));
    }

    public static function skills(CandidateProfile $profile): array
    {
        $skills = [];
        foreach (['skills', 'specialties', ...($profile->career_stage ? ['practical_skills'] : [])] as $field) {
            foreach ($profile->tags($field) as $skill) {
                $label = Str::squish($skill);
                if ($label !== '' && mb_strlen($label) <= 80) {
                    $skills[self::keyFor($label)] ??= $label;
                }
            }
        }

        return $skills;
    }

    #[Scope]
    protected function forProfile(Builder $query, CandidateProfile $profile): void
    {
        $query->whereHas('contact', fn ($contact) => $contact->where('candidate_profile_id', $profile->id));
    }

    #[Scope]
    protected function forEmployer(Builder $query, User $user): void
    {
        $query->whereHas('contact', fn ($contact) => $contact->where('sender_id', $user->id));
    }

    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereHas('contact', fn ($contact) => $contact->professionalConnection());
    }

    // Call after profile access is established. A removed skill must never transfer to its replacement.
    public static function showcase(CandidateProfile $profile, bool $employer): Collection
    {
        $skills = self::skills($profile);
        if (! $skills || $profile->visibility === 'private') {
            return collect();
        }

        return self::query()->forProfile($profile)->available()->where('status', 'endorsed')
            ->whereIn('visibility', $employer ? ['profile', 'employers'] : ['profile'])
            ->whereIn('skill_key', array_keys($skills))
            ->with('contact.company:id,name')->latest('responded_at')->get()
            ->groupBy(fn ($row) => $skills[$row->skill_key]);
    }

    public static function retireMissing(CandidateProfile $profile): void
    {
        self::query()->forProfile($profile)->whereIn('status', ['pending', 'endorsed'])
            ->whereNotIn('skill_key', array_keys(self::skills($profile)))
            ->update(['status' => 'removed', 'visibility' => 'private']);
    }
}
