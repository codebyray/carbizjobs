<?php

namespace App\Services;

use App\Enums\ApplicationTemplate;
use App\Models\ApplicationSubmission;
use App\Models\Interview;
use App\Models\JobOffer;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class ApplicationTimeline
{
    public function forCandidate(ApplicationSubmission $entry, User $viewer, ?JobOffer $offer): Collection
    {
        abort_unless($entry->user_id === $viewer->id, 404);
        $events = collect();
        $events->push($this->event($entry->created_at, 'Application submitted', 'paper-airplane', 'You'));
        if ($entry->reviewed_at) {
            $events->push($this->event($entry->reviewed_at, 'Reviewed by employer', 'eye', 'Application status'));
        }

        $invited = false;
        $decision = null;
        foreach ($entry->communications->reverse() as $update) {
            $invitation = $update->kind === $entry->invitation;
            $invited = $invited || $invitation;
            if ($update->kind === ApplicationTemplate::Rejection) {
                $decision = $update;

                continue;
            }
            $title = $update->kind->label().($invitation ? ' invitation' : '');
            $events->push($this->event($update->created_at, $title, $invitation ? 'calendar-days' : 'envelope', 'Employer', $update->body)
                + ['update' => $update]);
            if ($update->answered_at) {
                $events->push($this->event($update->answered_at, 'Your reply', 'chat-bubble-left', 'You', $update->answer));
            }
        }

        // Older invitations and decisions did not have a separate message.
        if ($entry->invited_at && ! $invited) {
            $events->push($this->event($entry->invited_at, $entry->invitation->label().' invitation', 'calendar-days', 'Employer', $entry->invitation->message()));
        }
        if ($entry->replied_at) {
            $events->push($this->event($entry->replied_at, $entry->interview_reply === 'interested'
                ? 'You expressed interest' : 'You declined the invitation', 'chat-bubble-left', 'You'));
        }

        if ($entry->interview_reply === 'interested' && ! $entry->withdrawn_at
            && (! $entry->rejected_at || ApplicationSubmission::contactable()->whereKey($entry->id)->exists())) {
            $this->interviews($events, $entry, $viewer);
        }
        if ($offer) {
            $this->offers($events, $offer, $viewer);
        }
        if ($entry->rejected_at) {
            $events->push($this->event($entry->rejected_at, 'Not selected', 'envelope', 'Employer',
                $decision?->body ?? ApplicationTemplate::Rejection->message()));
        }
        if ($entry->hired_at) {
            $events->push($this->event($entry->hired_at, 'Hire confirmed', 'check-circle', 'Employer'));
        }
        if ($entry->withdrawn_at) {
            $events->push($this->event($entry->withdrawn_at, 'Application withdrawn', 'archive-box', 'You'));
        }

        // Reverse insertion order breaks ties for milestones recorded in the same second.
        return $events->reverse()->sortByDesc('at')->values();
    }

    private function event(CarbonInterface $at, string $title, string $icon, string $source, ?string $body = null): array
    {
        return compact('at', 'title', 'icon', 'source', 'body');
    }

    private function interviews(Collection $events, ApplicationSubmission $entry, User $viewer): void
    {
        $meetings = Interview::visibleTo($viewer)->where('application_submission_id', $entry->id)
            ->orderBy('id')->get(['id', 'round_type', 'round_number', 'created_at', 'timezone', 'starts_at', 'status', 'active_until', 'slots']);

        $history = InterviewHistory::events($meetings, $entry);
        $recorded = $history->where('action', 'propose')->keyBy('interview_id');
        foreach ($meetings as $meeting) {
            if (! $recorded->has($meeting->id)) {
                // For older rounds we only know the creation time and latest schedule.
                $events->push($this->event($meeting->created_at, 'Interview times offered', 'calendar-days', 'Employer',
                    $meeting->roundLabel().' · '.$meeting->label()));
            }
        }

        foreach ($history as $change) {
            $events->push($this->event($change->at, $change->title, 'calendar-days',
                $change->source === 'Candidate' ? 'You' : $change->source, $change->details));
        }
    }

    private function offers(Collection $events, JobOffer $offer, User $viewer): void
    {
        $versions = $offer->versions()->visibleTo($viewer)->orderBy('id')
            ->get(['created_at', 'revision', 'status', 'resolved_at', 'expires_at', 'superseded_at', 'hired_at']);
        foreach ($versions as $version) {
            $events->push($this->event($version->created_at, $version->revision === 1 ? 'Job offer received' : 'Revised job offer', 'document-text', 'Employer'));
            if ($version->resolved_at) {
                $events->push($this->event($version->resolved_at, 'Offer '.$version->status, 'document-check',
                    $version->status === 'withdrawn' ? 'Employer' : 'You'));
            } elseif ($version->state() === 'expired') {
                $events->push($this->event($version->expires_at, 'Offer expired', 'clock', 'Application status'));
            }
        }
    }
}
