<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Interview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class InterviewHistory
{
    // Only calls from the shared scheduling workflow belong here. Internal edits never create events.
    public static function record(Interview $meeting, string $action): void
    {
        DB::table('application_interview_events')->insert([
            'interview_id' => $meeting->id, 'revision' => $meeting->revision,
            'action' => $action, 'starts_at' => $action === 'confirm' ? $meeting->starts_at : null,
            'created_at' => now(),
        ]);
    }

    // Use only the viewer's visible rounds. A final decision closes the appointment, but both
    // participants can still see the scheduling events shared before that decision.
    public static function events(Collection $meetings, ?ApplicationSubmission $entry): Collection
    {
        $closed = $entry?->rejected_at && $entry->interview_reply === 'interested'
            && ApplicationSubmission::contactable()->whereKey($entry->id)->exists();
        $history = DB::table('application_interview_events as events')
            ->join('interviews', 'interviews.id', '=', 'events.interview_id')
            ->where(function ($query) use ($meetings, $entry, $closed) {
                $query->whereIn('events.interview_id', $meetings->pluck('id'));
                if ($closed) {
                    $query->orWhere(fn ($direct) => $direct->where('interviews.application_submission_id', $entry->id)
                        ->where('interviews.job_listing_id', $entry->job_listing_id)
                        ->whereNull('interviews.contact_request_id')
                        ->where('events.created_at', '<=', $entry->rejected_at));
                }
            })
            ->orderBy('events.id')->get(['events.*', 'interviews.round_number', 'interviews.timezone']);

        $confirmed = [];
        foreach ($history as $change) {
            [$title, $source] = match ($change->action) {
                'propose' => ['Interview times offered', 'Employer'],
                'offer' => ['New interview times offered', 'Employer'],
                'confirm' => [isset($confirmed[$change->interview_id]) ? 'Interview rescheduled' : 'Interview confirmed', 'Candidate'],
                'request' => ['New interview times requested', 'Candidate'],
                'decline' => ['Interview declined', 'Candidate'],
                'cancel' => ['Interview cancelled', 'Interview'],
            };
            $details = 'Round '.$change->round_number;
            if ($change->starts_at) {
                $confirmed[$change->interview_id] = true;
                $details .= ' · '.CarbonImmutable::parse($change->starts_at)->setTimezone($change->timezone)->format('M j, Y · g:i A T');
            }
            $change->title = $title;
            $change->source = $source;
            $change->details = $details;
            $change->at = CarbonImmutable::parse($change->created_at);
        }

        return $history;
    }
}
