<?php

namespace App\Services;

use App\Models\Interview;

final class InterviewCalendar
{
    public static function render(Interview $interview): string
    {
        return CalendarEvent::render(
            'Interviews', 'interview-'.$interview->id, $interview->revision,
            $interview->updated_at, $interview->starts_at, $interview->active_until,
            'Interview · '.$interview->position().' · '.$interview->companyName(),
            $interview->location, Interview::FORMATS[$interview->format].' · '.route('interviews.show', $interview),
        );
    }
}
