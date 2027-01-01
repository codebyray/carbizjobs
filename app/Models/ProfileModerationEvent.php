<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['actor_id', 'action', 'revision', 'message', 'note'])]
final class ProfileModerationEvent extends Model
{
    public const ACTIONS = [
        'request' => 'Changes requested',
        'hide' => 'Hidden pending corrections',
        'submit' => 'Candidate requested review',
        'restore' => 'Hold lifted',
        'close' => 'Report reviewed',
    ];

    protected $hidden = ['message', 'note'];

    protected function casts(): array
    {
        return ['message' => 'encrypted', 'note' => 'encrypted'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
