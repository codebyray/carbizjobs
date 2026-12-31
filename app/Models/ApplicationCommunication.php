<?php

namespace App\Models;

use App\Enums\ApplicationTemplate;
use Illuminate\Database\Eloquent\Model;

final class ApplicationCommunication extends Model
{
    protected $hidden = ['body', 'answer', 'next_steps', 'expected_response_on'];

    protected function casts(): array
    {
        return [
            'kind' => ApplicationTemplate::class, 'body' => 'encrypted',
            'next_steps' => 'encrypted', 'expected_response_on' => 'immutable_date',
            'answer' => 'encrypted', 'answered_at' => 'immutable_datetime',
        ];
    }

    public function status(bool $candidate = false): string
    {
        if ($this->answered_at) {
            return $candidate ? 'Reply sent' : 'Candidate replied';
        }

        return $this->awaitingAnswer()
            ? ($candidate ? 'Information requested' : 'Waiting for information')
            : $this->kind->label();
    }

    public function followsInterview(?Interview $meeting): bool
    {
        return $this->kind === ApplicationTemplate::Consideration && $meeting?->canRecord()
            && $this->created_at->gte($meeting->active_until);
    }

    public function awaitingAnswer(): bool
    {
        return $this->kind === ApplicationTemplate::Question && ! $this->answered_at;
    }
}
