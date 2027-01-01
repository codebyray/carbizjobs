<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FinalistReview extends Model
{
    protected $hidden = ['feedback'];

    protected function casts(): array
    {
        return ['feedback' => 'encrypted', 'submitted_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime', 'due_on' => 'immutable_date'];
    }

    public function finalist(): BelongsTo
    {
        return $this->belongsTo(Finalist::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('submitted_at')->whereNull('cancelled_at');
    }

    public function notifyReviewer(User $user, bool $reminder = false): bool
    {
        return NoticeCenter::send($user, NoticeTopic::HiringTeam,
            $reminder ? 'Finalist evaluation due' : 'Finalist evaluation requested',
            'Review the candidate and share your recommendation with the hiring owner. Due '.$this->due_on->format('M j, Y').'.',
            'employer.finalists.show', ['id' => $this->finalist_id],
            'finalist-review-'.$this->id.($reminder ? '-due' : '-assigned'), ['review' => $this->id]);
    }

    public function canRespond(?User $user): bool
    {
        return $user && $this->reviewer_id === $user->id && ! $this->submitted_at && ! $this->cancelled_at
            && Finalist::visibleTo($user)->whereKey($this->finalist_id)->where('round', $this->round)
                ->whereIn('status', Finalist::OPEN)->first()?->canReview();
    }
}
