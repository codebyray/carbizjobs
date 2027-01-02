<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

final class CandidateResume extends Model
{
    public const LIMIT = 5;

    public const MAX_MB = 5;

    protected $hidden = ['label', 'filename', 'path', 'preview_text', 'resume_draft_id', 'draft_revision'];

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

    public function hasNewerDraft(Collection $revisions): bool
    {
        return $this->resume_draft_id && $revisions->has($this->resume_draft_id)
            && $revisions->get($this->resume_draft_id) !== $this->draft_revision;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
