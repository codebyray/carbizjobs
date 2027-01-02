<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class PrivateMessage extends Model
{
    protected $hidden = ['body', 'client_id'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'read_at' => 'datetime'];
    }

    public function contactRequest(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class);
    }

    public static function threadsFor(User $viewer, bool $question): Builder
    {
        return $question ? EmployerQuestion::conversationsFor($viewer) : ContactRequest::conversationsFor($viewer);
    }

    public function report(): HasOne
    {
        return $this->hasOne(MessageReport::class);
    }

    #[Scope]
    protected function unreadBy(Builder $query, User $viewer): void
    {
        $query->where('recipient_id', $viewer->id)->whereNull('read_at');
    }
}
