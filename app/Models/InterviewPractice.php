<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class InterviewPractice extends Model
{
    public const RATINGS = ['retry' => 'Needs work', 'building' => 'Getting there', 'ready' => 'Confident'];

    protected $hidden = ['questions', 'responses', 'interview_id', 'user_id'];

    protected function casts(): array
    {
        return [
            'questions' => 'array', 'responses' => 'encrypted:array',
            'revision' => 'integer', 'completed_at' => 'immutable_datetime',
        ];
    }

    public function answered(): int
    {
        return count(array_filter($this->responses, fn ($response) => $response['submitted']));
    }
}
