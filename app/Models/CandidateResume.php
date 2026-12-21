<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CandidateResume extends Model
{
    public const LIMIT = 5;

    public const MAX_MB = 5;

    protected $hidden = ['label', 'filename', 'path', 'preview_text'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'uploaded_at' => 'datetime',
            'label' => 'encrypted',
            'filename' => 'encrypted',
            'preview_text' => 'encrypted',
        ];
    }

    // Replacing the document changes the key, even when the filename stays the same.
    public function selectionKey(): string
    {
        return hash('sha256', $this->path);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
