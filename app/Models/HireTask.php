<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

final class HireTask extends Model
{
    public const MAX_PER_HIRE = 60;

    public const RULES = [
        'title' => 'required|string|max:160',
        'assignee' => 'required|in:employer,candidate',
        'day_offset' => 'required|integer|between:-90,90',
    ];

    protected $hidden = ['title'];

    protected function casts(): array
    {
        return [
            'title' => 'encrypted', 'day_offset' => 'integer', 'revision' => 'integer',
            'completed_at' => 'immutable_datetime', 'completed_due_on' => 'immutable_date',
        ];
    }

    public function dueOn(CarbonImmutable $start): CarbonImmutable
    {
        return $this->completed_due_on ?? $start->addDays($this->day_offset);
    }

    public static function timing(int $offset): string
    {
        if ($offset === 0) {
            return 'Start day';
        }

        return abs($offset).' '.str()->plural('day', abs($offset)).($offset < 0 ? ' before start' : ' after start');
    }
}
