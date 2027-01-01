<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class NewHire extends Model
{
    public const FOLLOW_UP_DAYS = [7, 30];

    public const RESPONSES = ['going_well' => 'Going well', 'talk' => 'Let’s talk'];

    public const CORRECTIONS = ['start' => 'Start date', 'location' => 'Reporting location', 'contact' => 'Hiring contact'];

    protected $primaryKey = 'job_offer_id';

    public $incrementing = false;

    protected $hidden = ['details', 'first_day', 'follow_ups'];

    protected static function booted(): void
    {
        self::saving(function (self $hire) {
            if (! $hire->exists || $hire->isDirty('details')) {
                $opens = $hire->startDay()->utc();
                if (! $hire->check_in_opens_at?->equalTo($opens)) {
                    $hire->check_in_opens_at = $opens;
                    $hire->candidate_confirmed_at = null;
                    $hire->employer_confirmed_at = null;
                    $hire->follow_ups = null;
                }
            }
            if ($hire->isDirty(['candidate_confirmed_at', 'employer_confirmed_at'])) {
                $hire->days_to_start = $hire->acceptanceDays();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'candidate_withdrew_at' => 'immutable_datetime', 'days_to_start' => 'integer', 'follow_ups' => 'encrypted:array',
            'check_in_opens_at' => 'immutable_datetime',
            'candidate_check_in_revision' => 'integer', 'employer_check_in_revision' => 'integer',
            'candidate_confirmed_at' => 'immutable_datetime', 'employer_confirmed_at' => 'immutable_datetime',
            'details' => 'encrypted:array', 'version' => 'integer',
            'first_day' => 'encrypted:array', 'first_day_revision' => 'integer',
            'first_day_shared_at' => 'immutable_datetime', 'first_day_acknowledged_at' => 'immutable_datetime',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'job_offer_id');
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('job_offer_id', JobOffer::visibleTo($viewer)->where('status', 'accepted')
            ->whereNotNull('hired_at')->whereNull('superseded_at')->select('id'));
    }

    #[Scope]
    protected function ongoing(Builder $query): void
    {
        $query->whereNull('candidate_withdrew_at');
    }

    public function started(): bool
    {
        return ! $this->candidate_withdrew_at && $this->candidate_confirmed_at && $this->employer_confirmed_at;
    }

    public function canWithdraw(): bool
    {
        return ! $this->candidate_withdrew_at && ! $this->candidate_confirmed_at && ! $this->employer_confirmed_at;
    }

    public function acceptanceDays(): ?int
    {
        if (! $this->started() || ! $this->offer->resolved_at) {
            return null;
        }

        $start = $this->startDay();
        $accepted = $this->offer->resolved_at->setTimezone($start->timezone)->startOfDay();

        return $start->lt($accepted) ? null : (int) $accepted->diffInDays($start);
    }

    public function isOwner(User $viewer): bool
    {
        return $this->offer->owner_id === $viewer->id;
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(HireTask::class, 'job_offer_id')->orderBy('day_offset')->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(HireQuestion::class, 'job_offer_id');
    }

    #[Scope]
    protected function withQuestionCounts(Builder $query): void
    {
        $query->withCount(['questions', 'questions as open_questions' => fn ($q) => $q->whereNull('answered_at')]);
    }

    public function startDay(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->startDetails()['start'], $this->offer->terms['fields']['zone'])->startOfDay();
    }

    public function checkInOpen(): bool
    {
        return ! $this->candidate_withdrew_at && $this->stage === 'ready' && $this->check_in_opens_at?->lte(now());
    }

    public function stepCount(): int
    {
        return 3 + ($this->checkInOpen() ? 2 : 0) + $this->tasks->count() + (int) ($this->first_day_revision > 0) + $this->questions_count;
    }

    public function progress(): int
    {
        $starts = $this->checkInOpen() ? (int) (bool) $this->candidate_confirmed_at + (int) (bool) $this->employer_confirmed_at : 0;

        return $starts + $this->planProgress() + $this->tasks->whereNotNull('completed_at')->count()
            + (int) (bool) $this->first_day_acknowledged_at + $this->questions_count - $this->open_questions;
    }

    public function planProgress(): int
    {
        return match ($this->stage) {
            'setup', 'changes' => 1,
            'review' => 2,
            'ready' => 3,
        };
    }

    public function nextStep(User $viewer): string
    {
        $mine = $this->isOwner($viewer) ? 'employer' : 'candidate';
        if ($this->checkInOpen() && ! ($mine === 'employer' ? $this->employer_confirmed_at : $this->candidate_confirmed_at)) {
            return $mine === 'employer' ? 'Confirm the new hire started' : 'Confirm you started';
        }
        if ($mine === 'employer' && $this->open_questions) {
            return 'Answer first-day questions';
        }
        if ($this->first_day_revision && ! $this->first_day_acknowledged_at) {
            if ($mine === 'employer' && ! $this->first_day_shared_at && $this->stage !== 'changes') {
                return 'Reshare first-day plan';
            }
            if ($mine === 'candidate' && $this->first_day_shared_at && $this->stage === 'ready') {
                return 'Acknowledge first-day plan';
            }
        }
        $open = $this->tasks->whereNull('completed_at');
        $count = $open->where('assignee', $mine)->count();
        if ($count) {
            return $count.' '.str()->plural('task', $count).' for you';
        }
        if ($this->stage === 'ready' && $open->isNotEmpty()) {
            return $mine === 'employer' ? 'Waiting for candidate tasks' : 'Waiting for employer tasks';
        }

        if ($this->stage === 'ready' && $this->open_questions) {
            return 'Waiting for an answer';
        }
        if ($this->stage === 'ready' && $this->first_day_revision && ! $this->first_day_acknowledged_at) {
            return $mine === 'employer' ? 'Waiting for acknowledgment' : 'Waiting for an updated plan';
        }

        if ($this->checkInOpen()) {
            return match (true) {
                ! $this->candidate_confirmed_at => 'Waiting for candidate check-in',
                ! $this->employer_confirmed_at => 'Waiting for employer check-in',
                default => 'Start confirmed by both',
            };
        }

        return $this->planStep($viewer);
    }

    public function planStep(User $viewer): string
    {
        $owner = $this->isOwner($viewer);

        return match ($this->stage) {
            'setup' => $owner ? 'Share start details' : 'Waiting for start details',
            'changes' => $owner ? 'Review requested change' : 'Waiting for an update',
            'review' => $owner ? 'Waiting for candidate review' : 'Review start details',
            'ready' => 'Start details confirmed',
        };
    }

    public function startDetails(): array
    {
        $terms = $this->offer->terms;

        return $this->details ?? [
            'start' => $terms['fields']['start'], 'location' => $terms['fields']['location'],
            'contact' => null, 'email' => null, 'phone' => null,
        ];
    }

    public function notifyParticipant(): void
    {
        $recipient = $this->stage === 'review' ? $this->offer->candidate_id : $this->offer->owner_id;
        $title = match ($this->stage) {
            'review' => 'Start details ready for review',
            'changes' => 'Start details need a correction',
            'ready' => 'Start details confirmed',
        };

        NoticeCenter::send(User::findOrFail($recipient), NoticeTopic::Offers,
            $title, 'Sign in to view your private new hire workspace.', 'hires.show', ['offer' => $this->getKey()],
            "hire-{$this->getKey()}-{$this->version}", ['version' => $this->version]);
    }
}
