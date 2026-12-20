<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

final class AdminAuditEvent extends Model
{
    protected $hidden = ['comment'];

    protected function casts(): array
    {
        return ['comment' => 'encrypted', 'suspended_until' => 'datetime'];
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
        $event->subject()->associate($subject);
        $event->action = $action;
        $event->outcome = 'pending';
        $event->saveOrFail();

        return $event;
    }

    public function finish(string $outcome): void
    {
        $this->outcome = $outcome;
        $this->saveOrFail();
    }
}
