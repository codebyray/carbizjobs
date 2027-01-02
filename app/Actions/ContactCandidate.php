<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\CandidateInterest;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EmployerQuestion;
use App\Models\JobInvitation;
use App\Models\RecruiterProfile;
use App\Models\User;
use App\Services\CompanyEntitlements;
use App\Services\NoticeCenter;
use App\Services\SourcingAttribution;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ContactCandidate
{
    public const NO_CONTACT_DETAILS = 'not_regex:~(?:https?://|www\.|\b[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|org|net|co|io|biz|us|info|jobs|me|ly|app)\b|[\w.+-]+@[\w.-]+\.\w+|(?:\d[ .()+-]*){10})~iu';

    public const MESSAGE_RULES = ['required', 'string', 'min:20', 'max:1500', self::NO_CONTACT_DETAILS];

    // All outreach paths hold the sender and company locks before reserving a contact.
    public static function reserve(User $sender, Employer $company): void
    {
        foreach (['hourly_limit' => now()->subHour(), 'daily_limit' => now()->subDay()] as $limit => $since) {
            $requests = ContactRequest::where('sender_id', $sender->id)->where('created_at', '>', $since)->count();
            $invites = JobInvitation::where('sender_id', $sender->id)->where('created_at', '>', $since)->count();
            $responses = CandidateInterest::where('owner_id', $sender->id)->where('invited_at', '>', $since)->count();
            if ($requests + $invites + $responses >= config('recruiting.'.$limit)) {
                throw ValidationException::withMessages(['limit' => 'You reached the contact request limit. Try again later.'])->status(429);
            }
        }
        (new CompanyEntitlements($company))->consumeContact();
    }

    public function send(User $sender, string $handle, array $data): ContactRequest
    {
        return DB::transaction(function () use ($sender, $handle, $data) {
            // Serialize sends across every company owned by the same account.
            $sender = User::lockForUpdate()->findOrFail($sender->id);
            abort_unless($sender->hasVerifiedEmail() && $sender->can('employer-portal'), 403);
            if ($sender->messagingPauseUntil()) {
                throw ValidationException::withMessages(['candidate' => 'Sending is temporarily paused. Check Messages for details.']);
            }
            $company = $sender->employers()->where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($data['employer_id']);
            $profile = CandidateProfile::visibleTo($sender)->where('handle', $handle)->where('user_id', '!=', $sender->id)
                ->where('accepts_contact', true)->lockForUpdate()->firstOrFail();
            if ($profile->contactRequests()->preventsContact($sender, $company->id)->exists()
                || $profile->jobInvitations()->preventsContact($sender)->exists()
                || CandidateInterest::invited()->where('owner_id', $sender->id)->where('user_id', $profile->user_id)->exists()) {
                throw ValidationException::withMessages(['candidate' => 'Another request is unavailable for this candidate.']);
            }
            if (! empty($data['job_listing_id']) && ! $company->publicOpenings()->whereKey($data['job_listing_id'])->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['job_listing_id' => 'Choose a live, non-confidential job at this company.']);
            }
            self::reserve($sender, $company);
            $contact = new ContactRequest;
            $contact->sender_id = $sender->id;
            $contact->employer_id = $company->id;
            $contact->recruiter_profile_id = RecruiterProfile::selectedId($company, $profile->user_id, $data['recruiter_profile_id'] ?? null);
            $contact->job_listing_id = $data['job_listing_id'] ?? null;
            $origin = SourcingAttribution::engage($data['origin'] ?? null, $sender, $profile->id, 'contacted', $company, $contact->job_listing_id);
            $contact->sourcing_channel = $origin['channel'] ?? null;
            $contact->introduction = $data['introduction'];
            $profile->contactRequests()->save($contact);

            NoticeCenter::send($profile->user, NoticeTopic::Inquiries, 'New employer contact request',
                'An approved employer sent you an introduction. Review it and choose whether to connect.',
                'candidate.contacts.index', ['request' => $contact->id], 'inquiry-'.$contact->id);

            return $contact;
        });
    }

    public function respond(User $candidate, int $id, string $action): void
    {
        DB::transaction(function () use ($candidate, $id, $action) {
            $profile = CandidateProfile::where('user_id', $candidate->id)->lockForUpdate()->firstOrFail();
            $contact = $profile->contactRequests()->lockForUpdate()->findOrFail($id);
            $latest = $profile->contactRequests()->where('sender_id', $contact->sender_id)
                ->orderByRaw("CASE WHEN status = 'blocked' THEN 0 ELSE 1 END")->latest('id')->value('id');
            $next = match ($action) {
                'accept' => $contact->canAccept() ? 'accepted' : null,
                'decline' => $contact->status === 'pending' ? 'declined' : null,
                'block' => in_array($contact->status, ['pending', 'accepted', 'declined', 'closed'], true) ? 'blocked' : null,
                'unblock' => $contact->status === 'blocked' ? 'closed' : null,
                default => null,
            };
            $blockingThread = $action === 'block' && $contact->status === 'accepted';
            if (($latest !== $contact->id && ! $blockingThread) || ! $next) {
                throw ValidationException::withMessages(['action' => 'This request has changed or is no longer available. Refresh and try again.']);
            }
            if ($action === 'block') {
                CandidateInterest::closeBetween($candidate->id, $contact->sender_id);
                EmployerQuestion::where('candidate_id', $candidate->id)->where('owner_id', $contact->sender_id)
                    ->whereNull('closed_at')->update(['closed_at' => now()]);
                $profile->jobInvitations()->where('sender_id', $contact->sender_id)->where('status', 'pending')
                    ->update(['status' => 'closed', 'responded_at' => now()]);
                $profile->contactRequests()->where('sender_id', $contact->sender_id)->whereKeyNot($contact->id)
                    ->whereIn('status', ['accepted', 'pending'])->update(['status' => 'closed', 'responded_at' => now()]);
            }
            $contact->status = $next;
            $contact->responded_at = now();
            $contact->saveOrFail();
            if (in_array($action, ['accept', 'block'], true)) {
                PortalChanged::notify($candidate, $contact->sender);
            }

            if (in_array($action, ['accept', 'decline'], true) && $contact->senderEligible()) {
                NoticeCenter::send($contact->sender, NoticeTopic::InquiryResponses,
                    $action === 'accept' ? 'Contact request accepted' : 'Contact request closed',
                    $action === 'accept' ? 'A candidate accepted your introduction. You can now message each other privately.' : 'A candidate declined your contact request.',
                    'employer.contacts.index', ['request' => $id], 'response-'.$id, ['status' => $next]);
            }
        });
    }
}
