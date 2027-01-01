<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Interview;
use App\Models\JobOffer;
use App\Models\PipelineEntry;

final readonly class RecruitingGuide
{
    private function __construct(public string $title, public string $reason, public ?string $action = null) {}

    public static function recommend(
        ?ApplicationSubmission $entry, ?PipelineEntry $card, ?Interview $meeting, ?JobOffer $offer,
        bool $owner, bool $canEdit, bool $contactable, ?string $contactStatus, bool $canRequest, bool $hasPositions, ?string $invitation = null,
    ): self {
        if (! $entry && ! $card) {
            return $hasPositions
                ? new self('Choose a position', 'Open the job you want to work on. Each position has its own interview and offer history.', 'positions')
                : ($canEdit
                    ? new self('Choose a job for this candidate', 'Adding a pipeline card keeps your notes and follow-ups with that position.', 'add')
                    : new self('Review the profile', 'Adding a candidate to the pipeline requires editing access.'));
        }
        if (! $owner) {
            return $entry && $canEdit && ! $entry->reviewed_at && ! $entry->hired_at && ! $entry->rejected_at
                ? new self('Review the shared application', 'Read the submission before marking it reviewed. The listing owner handles interviews and decisions.', 'review')
                : new self('Check pipeline activity', 'The listing owner manages invitations, private conversations and offers.', 'pipeline');
        }
        if (! $canEdit) {
            return new self('View recruiting details', 'Your current permissions allow viewing only.');
        }
        if ($entry?->hired_at || $offer?->hired_at) {
            return new self('Hiring complete', 'The hire has been confirmed for this position.', $offer ? 'offer' : null);
        }
        if ($entry?->rejected_at) {
            return new self('Decision sent', 'The application is closed. No further updates are needed.');
        }
        if ($offer?->state() === 'accepted') {
            return new self('Confirm the hire', 'The candidate accepted. Review the offer and confirm the hire separately.', 'offer');
        }
        if ($meeting?->active_until->isFuture()) {
            return match (true) {
                $meeting->status === 'requested' => new self('Offer new times', 'The candidate requested a change. Review the interview before offering alternatives.', 'interview'),
                $meeting->starts_at !== null => new self('Prepare for the interview', 'The time is confirmed. Open the interview to check details or reschedule.', 'interview'),
                default => new self('Waiting for a time selection', 'The invitation is open. Review the proposed times or cancel before sending a final decision.', 'interview'),
            };
        }
        if ($offer) {
            return $offer->state() === 'pending'
                ? new self('Await the offer response', 'An offer is pending. Review its deadline before taking another action.', 'offer')
                : new self('Review the offer outcome', 'The latest offer is '.$offer->state().'. Check its history before deciding how to follow up.', 'offer');
        }
        if ($card && in_array($card->stage, PipelineEntry::CLOSED, true)) {
            return new self('Pipeline card closed', 'Check the recorded stage before continuing. Changing a stage alone does not send a decision.', 'pipeline');
        }
        if ($entry && ! $contactable) {
            return new self('Updates unavailable', 'This application cannot receive updates right now. You can still review the submission.', 'application');
        }
        if ($invitation && ! $meeting && $contactStatus !== 'accepted') {
            return $invitation === 'pending'
                ? new self('Waiting for an invitation response', 'The candidate has been invited to apply for this job.', 'invitation')
                : new self('Invitation accepted', 'The candidate expressed interest. Wait for their application or request contact before scheduling.', 'invitation');
        }
        if (! $entry && $contactStatus !== 'accepted') {
            return match (true) {
                $contactStatus === 'pending' => new self('Wait for contact approval', 'A contact request is pending. Scheduling requires acceptance for this company.', 'contact'),
                $canRequest => new self('Request contact', 'Ask for contact permission for this company before scheduling an interview.', 'contact'),
                default => new self('Contact unavailable', 'Scheduling requires an accepted conversation with this company. A new request is currently unavailable.'),
            };
        }
        if ($meeting?->canRecord()) {
            return match ($meeting->attendance) {
                null => new self('Check who attended', 'Record the outcome before starting another round.', 'interview'),
                'completed' => new self('Decide next steps', 'Review the completed round and feedback before another interview or an offer.', 'history'),
                default => new self('Review attendance', 'Check the recorded outcome before following up.', 'history'),
            };
        }
        if ($meeting?->status === 'cancelled') {
            return new self('Offer replacement times', $meeting->reschedule_requested_at
                ? 'The candidate asked for replacement times. The original appointment stays cancelled.'
                : 'The previous appointment was cancelled. Offer new times if you want to continue.', 'interview');
        }
        if ($meeting?->status === 'declined') {
            return new self('Review the declined invitation', 'The candidate declined the proposed meeting. Review the history before following up.', 'history');
        }
        if (! $entry || $entry->interview_reply === 'interested') {
            return new self('Choose interview times', $meeting ? 'The previous invitation expired. Offer fresh time options.'
                : 'Offer specific times or let the candidate choose from your availability.', 'interview');
        }

        return match (true) {
            $entry->interview_reply === 'declined' => new self('Interview declined', 'The candidate declined this invitation. Review the application before a final decision.', 'application'),
            (bool) $entry->invited_at => new self('Awaiting interview reply', 'Scheduling becomes available when the candidate expresses interest.'),
            (bool) $entry->latestCommunication?->awaitingAnswer() => new self('Waiting for candidate information', 'Wait for the candidate to answer your question before sending another request or invitation.'),
            ! $entry->reviewed_at => new self('Review application', 'Read the submitted details first. Marking the application reviewed lets the candidate know.', 'review'),
            (bool) $entry->latestCommunication?->answered_at => new self('Review candidate reply', 'Read the latest response before deciding whether to invite the candidate.', 'reply'),
            default => new self('Respond to applicant', 'Send a personal update, ask for details or invite the candidate to interview.', 'message'),
        };
    }
}
