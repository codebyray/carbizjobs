<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Permission\Models\Role;

final class AdminAuditEvent extends Model
{
    protected $hidden = ['comment', 'change_set'];

    protected function casts(): array
    {
        return ['comment' => 'encrypted', 'change_set' => 'encrypted:array', 'suspended_until' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public static function begin(?User $actor, Model $subject, string $action): self
    {
        $event = new self;
        $event->actor()->associate($actor);
        // Previewing a configured feed must not create a provider record.
        if ($subject instanceof JobSource && ! $subject->exists) {
            $event->subject_type = $subject->getMorphClass();
            $event->subject_id = 0;
        } else {
            $event->subject()->associate($subject);
        }
        $event->reference = match (true) {
            $subject instanceof JobSource, $subject instanceof ProviderMonth => $subject->slug,
            $subject instanceof Role => $subject->name,
            default => null,
        };
        $event->action = $action;
        $event->outcome = 'pending';
        $event->saveOrFail();

        return $event;
    }

    // Callers supply only explicitly approved fields, never model or request dumps.
    public function compare(array $before, array $after): void
    {
        $diff = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $from = $before[$field] ?? null;
            $to = $after[$field] ?? null;
            if ($from !== $to) {
                $diff[$field] = [$from, $to];
            }
        }
        $this->change_set = $diff;
    }

    public static function review(ModerationReview $review): void
    {
        $job = $review->job_listing_id !== null;
        $action = $job ? match ($review->status) {
            'published' => 'job-publish', 'archived' => 'job-close', default => 'job-reject',
        } : match ($review->status) {
            'active' => $review->previous_status === 'suspended' ? 'company-reinstate' : 'company-approve',
            'suspended' => 'company-suspend', default => 'company-reject',
        };

        self::decision('review:'.$review->id, $review->reviewer_id, $job ? JobListing::class : Employer::class,
            $review->job_listing_id ?? $review->employer_id, $action, $review->previous_status, $review->status,
            $review->created_at, $review->notes);
    }

    public static function report(JobReport $report): void
    {
        self::decision('report:'.$report->id, $report->reviewed_by, JobReport::class, $report->id,
            'report-'.$report->resolution, 'open', $report->resolution, $report->reviewed_at);
    }

    private static function decision(string $origin, ?int $actor, string $type, int $id, string $action,
        string $from, string $to, \DateTimeInterface $when, ?string $comment = null): void
    {
        $event = new self;
        $event->forceFill([
            'origin' => $origin, 'actor_id' => $actor, 'subject_type' => $type, 'subject_id' => $id,
            'action' => $action, 'outcome' => 'completed', 'previous_status' => $from, 'new_status' => $to,
            'comment' => $comment, 'created_at' => $when, 'updated_at' => $when,
        ])->saveOrFail();
    }

    public static function socialConnection(User $user, ConnectedAccount $connection, bool $linked, bool $recovery = false): void
    {
        if (! $connection->staff && ! $user->usesStaffSignIn()) {
            return;
        }

        $event = self::begin($recovery ? null : $user, $user, $linked ? 'staff-connected' : 'staff-disconnected');
        $field = [$connection->provider->label() => $connection->staff ? 'Staff' : 'Member'];
        $event->compare($linked ? [] : $field, $linked ? $field : []);
        if ($recovery) {
            $event->comment = 'Disconnected during password recovery.';
        }
        $event->finish('completed');
    }

    public function finish(string $outcome): void
    {
        $this->outcome = $outcome;
        $this->saveOrFail();
    }
}
