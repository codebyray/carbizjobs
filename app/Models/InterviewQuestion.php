<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class InterviewQuestion extends Model
{
    public const TOPICS = [
        'technical' => 'Technical skills',
        'situational' => 'Situational judgment',
        'customer' => 'Customer service',
        'conflict' => 'Conflict resolution',
    ];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'revision' => 'integer'];
    }

    public static function roles(): array
    {
        return JobCategory::where('is_active', true)->whereHas('department', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->pluck('name', 'slug')->all();
    }

    public static function library(?string $role, ?string $topic): Collection
    {
        return self::where('published', true)
            ->where(fn ($query) => $query->whereNull('role')->orWhere('role', $role))
            ->when($topic, fn ($query) => $query->where('topic', $topic))
            ->orderByRaw('case when role is null then 1 else 0 end')->orderBy('id')
            ->get(['id', 'role', 'topic', 'title', 'guidance']);
    }

    // Prefer the selected role, and cover each available topic once in a mixed session.
    public static function draw(Collection $library, ?string $topic): array
    {
        $pool = $library->shuffle()->sortBy(fn ($question) => $question->role === null ? 1 : 0);
        $selected = $topic ? $pool->take(3) : $pool->unique('topic');

        return $selected->values()->map(fn ($question) => $question->only('id', 'topic', 'title', 'guidance'))->all();
    }
}
