<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

final class InterviewAvailability extends Model
{
    public const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public const BUFFERS = [0, 5, 10, 15, 30, 45, 60];

    public const NOTICES = [0, 1, 2, 4, 8, 12, 24, 48, 72];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $attributes = ['enabled' => false, 'buffer' => 15, 'notice' => 24, 'revision' => 0, 'hours' => '[]', 'exceptions' => '[]'];

    protected $hidden = ['hours', 'exceptions'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'hours' => 'array', 'exceptions' => 'array', 'revision' => 'integer',
            'buffer' => 'integer', 'notice' => 'integer'];
    }

    public function allows(CarbonImmutable $start, int $duration): bool
    {
        $local = $start->setTimezone($this->timezone);
        $end = $start->addMinutes($duration)->setTimezone($this->timezone);
        if (! $this->enabled || ! $local->isSameDay($end) || $local->offset !== $end->offset
            || in_array($local->toDateString(), $this->exceptions, true)) {
            return false;
        }

        foreach ($this->hours[$local->dayOfWeekIso] ?? [] as $window) {
            if ($local->format('H:i') >= $window['start'] && $end->format('H:i') <= $window['end']) {
                return true;
            }
        }

        return false;
    }
}
