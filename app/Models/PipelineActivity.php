<?php

namespace App\Models;

use App\Enums\HiringStage;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PipelineActivity extends Model
{
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    #[Scope]
    protected function readableBy(Builder $query, User $viewer): void
    {
        $query->where(fn ($q) => $q->whereNull('note')->orWhere('team_note', true)->orWhere('actor_id', $viewer->id));
    }

    protected $hidden = ['note'];

    protected function casts(): array
    {
        return ['assignment' => 'boolean', 'team_note' => 'boolean', 'stage' => HiringStage::class, 'previous_stage' => HiringStage::class, 'note' => 'encrypted', 'follow_up_on' => 'immutable_date'];
    }
}
