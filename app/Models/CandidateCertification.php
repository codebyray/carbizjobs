<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use App\Support\AutomotiveDetails;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CandidateCertification extends Model
{
    public const KINDS = ['ase' => 'ASE', 'manufacturer' => 'Manufacturer'];

    public const VISIBILITY = ['private' => 'Only me', 'employers' => 'Approved employers', 'profile' => 'Profile audience'];

    public const LIMIT = 40;

    public const MAX_MB = 5;

    public const REMINDERS = [30, 7, 1];

    protected $hidden = ['user_id', 'name', 'filename', 'path', 'mime', 'size', 'use_for_matching'];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'filename' => 'encrypted', 'issued_on' => 'immutable_date',
            'expires_on' => 'immutable_date', 'use_for_matching' => 'boolean', 'revision' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    public static function sendReminders(bool $preview): int
    {
        $dates = [];
        foreach (self::REMINDERS as $days) {
            $dates[today()->addDays($days)->toDateString()] = $days;
        }

        $count = 0;
        self::whereIn('expires_on', array_keys($dates))->with('user.roles.permissions', 'user.permissions')
            ->eachById(function (self $certificate) use ($dates, $preview, &$count) {
                $owner = $certificate->user;
                $topic = NoticeTopic::Certifications;
                if (! $owner || ! $topic->allowed($owner) || (! $topic->enabled($owner, 'inbox') && ! $topic->enabled($owner, 'mail'))) {
                    return;
                }

                $date = $certificate->expires_on->toDateString();
                $days = $dates[$date];
                if ($preview || NoticeCenter::send($owner, $topic, 'Certification renewal reminder',
                    'A certification expires on '.$certificate->expires_on->format('M j, Y').'. Update it after renewal to keep it current.',
                    'candidate.certifications.index', [], "certification-$certificate->id-$date-$days",
                    ['certification' => $certificate->id, 'expiry' => $date, 'days' => $days])) {
                    $count++;
                }
            });

        return $count;
    }

    public static function reminderCurrent(User $user, array $context, bool $forDelivery): bool
    {
        return NoticeTopic::Certifications->allowed($user)
            && (! $forDelivery || today()->addDays($context['days'])->toDateString() === $context['expiry'])
            && $user->certifications()->current()->whereKey($context['certification'])->where('expires_on', $context['expiry'])->exists();
    }
}
