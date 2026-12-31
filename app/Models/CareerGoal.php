<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CareerGoal extends Model
{
    public const LIMIT = 30;

    public const STEPS = 12;

    protected $hidden = ['user_id', 'title', 'role', 'milestones'];

    protected function casts(): array
    {
        return ['title' => 'encrypted', 'role' => 'encrypted', 'target_on' => 'immutable_date',
            'milestones' => 'encrypted:array', 'revision' => 'integer', 'completed_on' => 'immutable_date'];
    }

    public function done(): int
    {
        return count(array_filter(array_column($this->milestones, 'completed_on')));
    }

    public function setSteps(array $titles): void
    {
        $previous = array_column($this->milestones ?? [], 'completed_on', 'title');
        $this->milestones = array_map(fn ($title) => [
            'title' => $title, 'completed_on' => $previous[$title] ?? null,
        ], $titles);
    }

    public function toggle(?int $step): void
    {
        $steps = $this->milestones;
        if ($step === null) {
            if (! $this->completed_on && $this->done() !== count($steps)) {
                throw ValidationException::withMessages(['goal' => 'Finish the remaining milestones before completing this goal.']);
            }
            $this->completed_on = $this->completed_on ? null : today();

            return;
        }

        abort_unless(isset($steps[$step]) && ! $this->completed_on, 404);
        $steps[$step]['completed_on'] = $steps[$step]['completed_on'] ? null : today()->toDateString();
        $this->milestones = $steps;
    }
}
