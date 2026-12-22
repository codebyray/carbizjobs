<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InterviewScorecard extends Model
{
    public const CRITERIA = [
        'skills' => ['Job skills', 'Can they perform the core tasks of this role?'],
        'experience' => ['Relevant experience', 'How well do their examples match the work?'],
        'problem_solving' => ['Problem solving', 'How do they diagnose issues and check their work?'],
        'communication' => ['Communication', 'Can they explain decisions to customers or coworkers?'],
        'teamwork' => ['Teamwork', 'How do they handle handoffs and work with others?'],
    ];

    public const RATINGS = [
        1 => 'Well below expectations', 2 => 'Below expectations', 3 => 'Meets expectations',
        4 => 'Exceeds expectations', 5 => 'Exceptional', 0 => 'Not assessed',
    ];

    public const RECOMMENDATIONS = [
        'strong_hire' => 'Strong hire', 'hire' => 'Hire', 'hold' => 'Hold for discussion', 'no_hire' => 'Do not hire',
    ];

    public const NOTES = [
        'strengths' => 'Strengths', 'concerns' => 'Concerns', 'notes' => 'Follow-up questions and notes',
    ];

    protected $hidden = ['feedback'];

    protected function casts(): array
    {
        return ['feedback' => 'encrypted:array', 'revision' => 'integer', 'submitted_at' => 'immutable_datetime'];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function average(): ?float
    {
        return collect($this->feedback['ratings'])->filter()->avg();
    }
}
