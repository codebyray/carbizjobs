<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use App\Support\AutomotiveDetails;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

final class CandidateCertification extends Model
{
    public const KINDS = ['ase' => 'ASE', 'manufacturer' => 'Manufacturer'];

    public const VISIBILITY = ['private' => 'Only me', 'employers' => 'Approved employers', 'profile' => 'Profile audience'];

    public const LIMIT = 40;

    public const MAX_MB = 5;

    public const REMINDERS = [30, 7, 1];

    protected $hidden = ['user_id', 'name', 'filename', 'path', 'mime', 'size', 'use_for_matching', 'reviews', 'latestReview'];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'filename' => 'encrypted', 'issued_on' => 'immutable_date',
            'expires_on' => 'immutable_date', 'use_for_matching' => 'boolean', 'revision' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CertificationReview::class);
    }

    public function latestReview(): HasOne
    {
        return $this->hasOne(CertificationReview::class)->latestOfMany();
    }

    public function reviewDetails(): array
    {
        return [$this->kind, $this->name, $this->issued_on?->toDateString(), $this->expires_on?->toDateString(), $this->path];
    }

    public function readDocument(): ?string
    {
        $encrypted = $this->path ? Storage::disk('local')->get($this->path) : null;
        if ($encrypted === null) {
            return null;
        }

        try {
            $bytes = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }

        return $bytes !== '' && strlen($bytes) === $this->size ? $bytes : null;
    }

    public function setAudience(string $visibility): void
    {
        if ($this->exists && $this->visibility !== $visibility) {
            $this->reviews()->where('badge_visible', true)->update(['badge_visible' => false]);
        }
        $this->visibility = $visibility;
        $this->shared_label = $visibility === 'private' ? null : $this->label();
    }

    public function label(): string
    {
        return $this->kind === 'ase' ? 'ASE '.$this->name : $this->name;
    }

    public function field(): string
    {
        return $this->kind.'_certifications';
    }

    public function key(): string
    {
        return AutomotiveDetails::key($this->field(), $this->name);
    }

    public function expired(): bool
    {
        return $this->expires_on && $this->expires_on->lt(today());
    }

    #[Scope]
    protected function current(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', today()->toDateString()));
    }

    #[Scope]
    protected function shared(Builder $query, bool $employer): void
    {
        $query->current()->whereIn('visibility', $employer ? ['profile', 'employers'] : ['profile']);
    }

    // Used only as a correlated EXISTS. Never hydrate a review or evidence in a shared view.
    private static function visibleBadge(Builder $review): void
    {
        $review->approved()->where('badge_visible', true)
            ->where('candidate_certifications.kind', 'ase')->whereNotNull('candidate_certifications.path');
    }

    #[Scope]
    protected function badges(Builder $query, bool $employer): void
    {
        $query->shared($employer)->whereHas('latestReview', self::visibleBadge(...));
    }

    #[Scope]
    protected function forDisplay(Builder $query, bool $employer): void
    {
        $query->shared($employer)->select('user_id', 'shared_label', 'visibility')
            ->withExists(['latestReview as document_reviewed' => self::visibleBadge(...)]);
    }

    // Display live badges alongside authorized submissions, never in the saved applicant snapshot.
    public static function forApplicants(User $viewer, Collection $candidateIds): Collection
    {
        if ($candidateIds->isEmpty()) {
            return collect();
        }

        return self::query()->badges(CandidateProfile::approvedEmployer($viewer))
            ->whereIn('user_id', $candidateIds)
            ->whereIn('user_id', CandidateProfile::visibleTo($viewer)->select('user_id'))
            ->get(['user_id', 'shared_label'])->groupBy('user_id');
    }

    // A managed entry supersedes the same free-text preference even when expired or opted out.
    public static function withoutManaged(array $preferences, iterable $certifications): array
    {
        foreach ($certifications as $certification) {
            $field = $certification->field();
            if (! empty($preferences[$field])) {
                $key = $certification->key();
                $preferences[$field] = array_values(array_filter($preferences[$field],
                    fn ($name) => AutomotiveDetails::key($field, $name) !== $key));
            }
        }

        return $preferences;
    }

    // Access and badge queries enforce expiration even before the hourly task runs.
    private static function closeExpiredReviews(): void
    {
        $expired = CertificationReview::whereHas('certification', fn ($q) => $q->where('expires_on', '<', today()->toDateString()));
        (clone $expired)->where('status', 'pending')->update(['status' => 'expired']);
        $expired->where('badge_visible', true)->update(['badge_visible' => false]);
    }

    public static function sendReminders(bool $preview): int
    {
        if (! $preview) {
            self::closeExpiredReviews();
        }

        $dates = [today()->subDay()->toDateString() => -1];
        foreach (self::REMINDERS as $days) {
            $dates[today()->addDays($days)->toDateString()] = $days;
        }

        $count = 0;
        self::whereIn('expires_on', array_keys($dates))->with('user.roles.permissions', 'user.permissions', 'latestReview:id,candidate_certification_id,status,superseded_at')
            ->eachById(function (self $certificate) use ($dates, $preview, &$count) {
                $owner = $certificate->user;
                $topic = NoticeTopic::Certifications;
                if (! $owner || ! $topic->allowed($owner) || (! $topic->enabled($owner, 'inbox') && ! $topic->enabled($owner, 'mail'))) {
                    return;
                }

                $date = $certificate->expires_on->toDateString();
                $days = $dates[$date];
                $expired = $days < 0;
                $message = 'A certification '.($expired ? 'expired' : 'expires').' on '.$certificate->expires_on->format('M j, Y').'. ';
                $review = $certificate->latestReview;
                $context = ['certification' => $certificate->id, 'expiry' => $date, 'days' => $days];
                if ($review?->status === 'approved' && ! $review->superseded_at) {
                    $context['review'] = $review->id;
                    $message .= $expired ? 'The review badge is no longer available.' : 'The review badge ends after that date.';
                    $message .= ' Submit updated proof to request a new review.';
                } else {
                    $message .= $expired ? 'Update it after renewal to restore matching and sharing under your settings.' : 'Update it after renewal to keep it current.';
                }
                if ($preview || NoticeCenter::send($owner, $topic, $expired ? 'Certification expired' : 'Certification renewal reminder', $message,
                    'candidate.certifications.index', [], "certification-$certificate->id-$date-$days",
                    $context)) {
                    $count++;
                }
            });

        return $count;
    }

    public static function reminderCurrent(User $user, array $context, bool $forDelivery): bool
    {
        return NoticeTopic::Certifications->allowed($user)
            && (! $forDelivery || today()->addDays($context['days'])->toDateString() === $context['expiry'])
            && $user->certifications()->whereKey($context['certification'])->where('expires_on', $context['expiry'])
                ->when($context['review'] ?? null, fn ($q, $id) => $q->whereHas('latestReview', fn ($review) => $review->approved()->whereKey($id)))
                ->when($context['days'] >= 0, fn ($q) => $q->current(), fn ($q) => $q->where('expires_on', '<', today()->toDateString()))
                ->exists();
    }
}
