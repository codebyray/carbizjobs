<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EventInvitation extends Model
{
    public const PERMISSIONS = ['applications.own.view', 'applications.own.update'];

    protected $hidden = ['message'];

    protected function casts(): array
    {
        return ['message' => 'encrypted'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(HiringEvent::class, 'hiring_event_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class, 'contact_request_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(GeneralApplication::class, 'general_application_id');
    }

    // Only existing relationships with this exact host. Never expose account names or emails.
    public static function audience(HiringEvent $event, User $owner, string $source): Builder
    {
        $excluded = EventInvitation::where('hiring_event_id', $event->id)->select('user_id')->unionAll(EventRegistration::where('hiring_event_id', $event->id)->select('user_id'));
        if ($source === 'interests') {
            return CandidateInterest::receivedBy($owner)->whereNotNull('community_at')
                ->where('employer_id', $event->employer_id)->whereNotIn('user_id', $excluded);
        }
        if ($source === 'community') {
            return GeneralApplication::receivedBy($owner)->community()->where('employer_id', $event->employer_id)
                ->where('withdrawn', false)->where('user_id', '!=', $owner->id)->whereNotIn('user_id', $excluded);
        }

        return ContactRequest::activeConversation()->where('sender_id', $owner->id)->where('employer_id', $event->employer_id)
            ->whereHas('profile', fn ($profile) => $profile->where('accepts_contact', true)->whereNotIn('user_id', $excluded)
                ->whereNotIn('user_id', MessageReport::paused()->select('sender_id'))
                ->whereDoesntHave('contactRequests', fn ($q) => $q->where('sender_id', $owner->id)->where('status', 'blocked')))
            ->with('profile:id,user_id,display_name');
    }

    // The same grant must still be valid at read time and when queued mail is delivered.
    #[Scope]
    protected function pendingFor(Builder $query, User $candidate): void
    {
        $query->where('user_id', $candidate->id)->whereNull('dismissed_at')
            ->whereNotIn('sender_id', MessageReport::paused()->select('sender_id'))
            ->whereNotIn('user_id', MessageReport::paused()->select('sender_id'))
            ->whereNotIn('sender_id', ContactRequest::receivedBy($candidate)->where('status', 'blocked')->select('sender_id'))
            ->whereHas('event', fn ($event) => $event->visible()->whereColumn('owner_id', 'event_invitations.sender_id')
                ->where('starts_at', '>', now())->where(fn ($q) => $q->whereNull('registration_closes_at')->orWhere('registration_closes_at', '>', now()))
                ->whereHas('company.user', fn ($user) => $user->activePortalMember('employer', ...self::PERMISSIONS))
                ->whereDoesntHave('registrations', fn ($entry) => $entry->where('user_id', $candidate->id))
                ->where(fn ($grants) => $grants
                    ->whereExists(ContactRequest::activeConversation()->receivedBy($candidate)
                        ->whereColumn('contact_requests.id', 'event_invitations.contact_request_id')
                        ->whereColumn('contact_requests.employer_id', 'hiring_events.employer_id')
                        ->whereColumn('contact_requests.sender_id', 'event_invitations.sender_id')
                        ->whereHas('profile', fn ($profile) => $profile->where('accepts_contact', true)))
                    ->orWhereExists(CandidateInterest::active()->whereNotNull('community_at')->where('user_id', $candidate->id)
                        ->whereColumn('candidate_interests.id', 'event_invitations.candidate_interest_id')
                        ->whereColumn('candidate_interests.employer_id', 'hiring_events.employer_id')
                        ->whereColumn('candidate_interests.owner_id', 'event_invitations.sender_id'))
                    ->orWhereExists(GeneralApplication::community()->where('withdrawn', false)->where('user_id', $candidate->id)
                        ->whereColumn('general_applications.id', 'event_invitations.general_application_id')
                        ->whereColumn('general_applications.employer_id', 'hiring_events.employer_id')
                        ->whereColumn('general_applications.owner_id', 'event_invitations.sender_id')
                        ->whereHas('candidate', fn ($user) => $user->activePortalMember('candidate', 'candidate.dashboard.view', 'applications.own.view')))));
    }
}
