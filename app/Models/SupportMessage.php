<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SupportMessage extends Model
{
    protected $hidden = ['body', 'attachments'];

    protected function casts(): array
    {
        return ['staff' => 'boolean', 'internal' => 'boolean', 'body' => 'encrypted', 'attachments' => 'encrypted:array'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
