<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ResumeDraft extends Model
{
    public const TEMPLATES = ['modern' => 'Modern', 'classic' => 'Classic', 'compact' => 'Compact'];

    public const VERSIONS = 10;

    public const SECTIONS = ['summary', 'skills', 'certifications', 'experience', 'education', 'accomplishments'];

    public const LIMIT = 12;

    protected $hidden = ['user_id', 'label', 'content', 'revision'];

    public function versionName(): string
    {
        return $this->label ?? 'My resume';
    }

    protected function casts(): array
    {
        return ['label' => 'encrypted', 'content' => 'encrypted:array'];
    }
}
