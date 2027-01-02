<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class InterviewAnswer extends Model
{
    public const KINDS = ['accomplishment' => 'Accomplishment', 'star' => 'STAR answer'];

    public const COMPETENCIES = [
        'technical' => 'Technical expertise',
        'diagnosis' => 'Diagnostics and problem solving',
        'quality' => 'Quality and attention to detail',
        'safety' => 'Safety',
        'customer' => 'Customer service',
        'conflict' => 'Conflict resolution',
        'communication' => 'Communication',
        'teamwork' => 'Teamwork',
        'leadership' => 'Leadership and mentoring',
        'sales' => 'Sales and negotiation',
        'efficiency' => 'Productivity and efficiency',
        'learning' => 'Learning and adaptability',
        'other' => 'Other',
    ];

    public const PARTS = [
        'situation' => ['Situation', 'What was happening at the shop or dealership?', 600],
        'task' => ['Task', 'What were you responsible for?', 400],
        'action' => ['Action', 'What did you do and why?', 1100],
        'result' => ['Result', 'What changed? Include a measurable outcome if you have one.', 600],
    ];

    protected $hidden = ['user_id', 'kind', 'role', 'competency', 'title', 'details', 'portfolio_project_id', 'candidate_certification_id'];

    protected function casts(): array
    {
        return ['title' => 'encrypted', 'details' => 'encrypted:array', 'revision' => 'integer'];
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $candidate): void
    {
        $query->where('user_id', $candidate->id);
    }

    // Only the story is reusable. Never include linked records, documents or private metadata.
    public function narrative(): string
    {
        $details = $this->details;
        $parts = [];
        foreach (self::PARTS as $field => $definition) {
            if (filled($details[$field] ?? null)) {
                $parts[] = $details[$field];
            }
        }

        return implode("\n\n", $parts);
    }
}
