<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', ...JobTemplate::FIELDS])]
class JobTemplate extends Model
{
    // Only these fields may travel in either direction between a job and a template.
    public const FIELDS = [
        'title', 'job_category_id', 'employment_type_id', 'summary',
        'description', 'benefits', 'is_confidential',
    ];

    protected function casts(): array
    {
        return ['is_confidential' => 'boolean'];
    }
}
