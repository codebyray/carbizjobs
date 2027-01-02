<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Deliberately separate from the employer's brief and shared interview history.
final class InterviewPreparation extends Model
{
    public const REFLECTION_PROMPTS = [
        'answers' => ['What did you learn?', 'Capture answers about scheduling, compensation, training or shop culture.'],
        'strengths' => ['What went well?', 'Which example or skill resonated with the team?'],
        'improve' => ['What would you do differently?', 'Which question would you like to practice again?'],
        'next_steps' => ['What happens next?', 'Note any promised materials, next round or expected decision date.'],
    ];

    protected $hidden = ['completed', 'talking_points', 'notes', 'questions', 'reflection', 'follow_up_at', 'follow_up_done_at', 'follow_up_reminded_at', 'follow_up_version'];

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    #[Scope]
    protected function pendingFor(Builder $query, User $candidate): void
    {
        $query->where('user_id', $candidate->id)->whereNotNull('follow_up_at')->whereNull('follow_up_done_at')
            ->whereHas('interview', fn ($meeting) => $meeting->endedFor($candidate));
    }

    protected function casts(): array
    {
        return [
            'completed' => 'encrypted:array',
            'talking_points' => 'encrypted',
            'notes' => 'encrypted',
            'questions' => 'encrypted',
            'reflection' => 'encrypted:array',
            'follow_up_at' => 'immutable_datetime',
            'follow_up_done_at' => 'immutable_datetime',
            'follow_up_reminded_at' => 'immutable_datetime',
            'follow_up_version' => 'integer',
            'revision' => 'integer',
        ];
    }
}
