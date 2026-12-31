<?php

namespace App\Models;

use App\Events\PortalChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitingTask extends Model
{
    protected $attributes = ['status' => 'open', 'revision' => 1];

    protected $hidden = ['title'];

    protected function casts(): array
    {
        return ['title' => 'encrypted', 'due_on' => 'immutable_date', 'revision' => 'integer'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(PipelineEntry::class, 'pipeline_entry_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function canManage(User $viewer, PipelineEntry $card): bool
    {
        return $card->user_id === $viewer->id || $this->creator_id === $viewer->id;
    }

    public function returnToOwner(int $owner, User $actor): void
    {
        $this->assignee_id = $owner;
        $this->revision++;
        $this->saveOrFail();
        $this->logChange($actor, 'reassigned');
        PortalChanged::notify($this->assignee);
    }

    public function logChange(User $actor, string $action): void
    {
        PipelineActivity::forceCreate([
            'pipeline_entry_id' => $this->pipeline_entry_id, 'actor_id' => $actor->id,
            'recruiting_task_id' => $this->id, 'task_action' => $action, 'assignee_id' => $this->assignee_id,
        ]);
    }
}
