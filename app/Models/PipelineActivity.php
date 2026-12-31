<?php

namespace App\Models;

use App\Enums\HiringStage;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class PipelineActivity extends Model
{
    public const RECOMMENDATIONS = [
        'advance' => 'Advance', 'discuss' => 'Discuss further', 'pass' => 'Do not advance',
    ];

    public function mentions(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'pipeline_mentions');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(RecruitingTask::class, 'recruiting_task_id');
    }

    public function taskLabel(): string
    {
        $name = $this->assignee?->name ?? 'Former teammate';

        return match ($this->task_action) {
            'assigned' => 'Task assigned to '.$name,
            'reassigned' => 'Task reassigned to '.$name,
            'completed' => 'Task completed',
            'cancelled' => 'Task cancelled',
        };
    }

    public function noteLabel(): string
    {
        if ($this->recommendation) {
            return 'Evaluation · '.self::RECOMMENDATIONS[$this->recommendation];
        }

        return $this->team_note ? 'Team note' : 'Private note';
    }

    public function mentionNames(): string
    {
        return $this->mentions->map(fn ($person) => '@'.$person->name)->join(', ');
    }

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
