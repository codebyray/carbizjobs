<?php

namespace App\Notifications;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Enums\SupportAction;
use App\Models\CandidateCertification;
use App\Models\CandidateInterest;
use App\Models\CertificationReview;
use App\Models\ContactRequest;
use App\Models\ContentDispute;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Models\EmployerProspect;
use App\Models\EmployerVerification;
use App\Models\EventInvitation;
use App\Models\Finalist;
use App\Models\FinalistReview;
use App\Models\HiringEvent;
use App\Models\HiringMember;
use App\Models\Interview;
use App\Models\InterviewPreparation;
use App\Models\JobInvitation;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\JobReport;
use App\Models\MessageReport;
use App\Models\NewHire;
use App\Models\PipelineEntry;
use App\Models\PlanBilling;
use App\Models\PrivateMessage;
use App\Models\ProfessionalReference;
use App\Models\ProfessionalReferenceShare;
use App\Models\ProfileReport;
use App\Models\RecruiterProfile;
use App\Models\Referral;
use App\Models\SkillEndorsement;
use App\Models\SupportTicket;
use App\Models\TradeSchool;
use App\Models\User;
use App\Services\ApplicantReminders;
use App\Services\ApplicationNotices;
use App\Services\CandidateSearchAlerts;
use App\Services\EventReminders;
use App\Services\ListingMaintenance;
use App\Services\NewHireReminders;
use App\Services\OnboardingReminders;
use App\Services\RecruitingReminders;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PortalNotice extends Notification
{
    public function __construct(public NoticeTopic $topic, public array $details) {}

    public function isActionable(User $user, bool $forDelivery = false): bool
    {
        $parameters = $this->details['parameters'];
        $id = $parameters[0] ?? null;
        if ($interest = $this->details['context']['interest'] ?? null) {
            return $this->topic->allowed($user) && match ($this->topic) {
                NoticeTopic::ApplicantActivity => CandidateInterest::receivedBy($user)->whereKey($interest)->exists(),
                NoticeTopic::JobInvitations => CandidateInterest::invited()->where('user_id', $user->id)->whereKey($interest)->exists(),
                default => false,
            };
        }

        if ($this->topic === NoticeTopic::References) {
            $context = $this->details['context'];
            if (isset($context['share'])) {
                return $user->can('employer-portal') && ProfessionalReferenceShare::readableBy($user)->whereKey($context['share'])->exists();
            }

            return $user->can(['candidate-portal', 'profile.own.view']) && ProfessionalReference::ownedBy($user)
                ->whereKey($context['reference'])->where('status', $context['status'])->exists();
        }

        if ($this->topic === NoticeTopic::Endorsements) {
            $context = $this->details['context'];
            if ($context['status'] === 'removed') {
                return SkillEndorsement::whereKey($context['id'])->where('status', 'removed')
                    ->whereHas('contact', fn ($q) => $this->details['route'] === 'employer.endorsements.index'
                        ? $q->where('sender_id', $user->id) : $q->receivedBy($user))->exists();
            }
            $incoming = $context['status'] === 'pending';

            return $this->topic->allowed($user) && $user->can($incoming ? 'employer-portal' : ['candidate-portal', 'profile.own.view'])
                && SkillEndorsement::available()->whereKey($context['id'])->where('status', $context['status'])
                    ->whereHas('contact', fn ($q) => $incoming ? $q->where('sender_id', $user->id) : $q->receivedBy($user))->exists();
        }

        if ($this->topic === NoticeTopic::HiringTeam && isset($this->details['context']['recruiter'])) {
            $context = $this->details['context'];
            $profile = RecruiterProfile::eligible()->whereKey($context['recruiter']);

            return $this->topic->allowed($user) && ($context['pending']
                ? $user->can('company.own.update') && $profile->where('owner_id', $user->id)->whereNull('approved_at')->exists()
                : $profile->where('user_id', $user->id)->whereNotNull('approved_at')->exists());
        }

        if ($this->topic === NoticeTopic::HiringTeam && $this->details['route'] === 'employer.finalists.show') {
            $review = $this->details['context']['review'] ?? null;

            return $review
                ? (bool) FinalistReview::where('finalist_id', $parameters['id'])->find($review)?->canRespond($user)
                : Finalist::visibleTo($user)->where('owner_id', $user->id)->whereKey($parameters['id'])->exists();
        }

        if ($this->topic === NoticeTopic::HiringTeam && $this->details['route'] === 'employer.pipeline.record') {
            $context = $this->details['context'];
            $card = PipelineEntry::forTeam($user, isset($context['task']))->find($parameters['id']);
            if (! $card) {
                return false;
            }

            return isset($context['task'])
                ? $user->can('applications.own.update') && $card->tasks()->whereKey($context['task'])
                    ->where('assignee_id', $user->id)->where('revision', $context['revision'])->where('status', 'open')->exists()
                : $card->activities()->where('team_note', true)->whereKey($context['mention'])
                    ->whereHas('mentions', fn ($q) => $q->whereKey($user->id))->exists();
        }

        if ($this->topic === NoticeTopic::Upgrades && isset($this->details['context']['referral'])) {
            return $user->can(['employer-portal', 'company.own.view']) && ! $user->can('admin.access')
                && Referral::whereKey($this->details['context']['referral'])
                    ->whereHas('link', fn ($q) => $q->where('user_id', $user->id)
                        ->whereHas('company', fn ($company) => $company->where('user_id', $user->id)->where('status', EmployerStatus::Active)))
                    ->when($forDelivery, fn ($q) => $q->where('expires_at', '>', now())->doesntHave('order'))->exists();
        }

        if (isset($this->details['context']['support_action'])) {
            $context = $this->details['context'];
            $ticket = SupportTicket::where('reference', $id)->whereNotNull('verified_at')->first();

            return $ticket && $this->topic->allowed($user)
                && ($this->topic === NoticeTopic::SupportQueue || $ticket->user_id === $user->id)
                && SupportAction::from($context['support_action'])->current($ticket, $context['at']);
        }

        if ($this->topic === NoticeTopic::Offers) {
            if ($this->details['route'] === 'hires.show') {
                $workspace = NewHire::visibleTo($user)->whereKey($parameters['offer']);
                $context = $this->details['context'];
                if (! $forDelivery) {
                    return $workspace->exists();
                }
                if (isset($context['withdrawal'])) {
                    return $workspace->whereNotNull('candidate_withdrew_at')->exists();
                }
                $workspace->ongoing();
                if (isset($context['follow_up'])) {
                    $hire = $workspace->where('version', $context['version'])->first();

                    return $hire?->started() && isset($hire->follow_ups[$context['role']][$context['follow_up']]['response']);
                }
                if (isset($context['check_in_revision'])) {
                    return $workspace->where('version', $context['version'])
                        ->where($context['by_owner'] ? 'employer_check_in_revision' : 'candidate_check_in_revision', $context['check_in_revision'])->exists();
                }
                if (isset($context['first_day_revision'])) {
                    return $workspace->where('first_day_revision', $context['first_day_revision'])
                        ->whereNotNull('first_day_shared_at')->whereNull('first_day_acknowledged_at', 'and', $context['acknowledged'])->exists();
                }
                if (isset($context['question'])) {
                    return $workspace->whereHas('questions', fn ($q) => $q->whereKey($context['question'])
                        ->whereNull('answered_at', 'and', $context['answered']))->exists();
                }

                return $workspace->where('version', $context['version'])->exists();
            }
            $offer = JobOffer::visibleTo($user)->whereNull('superseded_at')->find($parameters['offer']);

            return $offer && (! $forDelivery || ($offer->state() === $this->details['context']['state']
                && ! $offer->newHire?->candidate_withdrew_at));
        }

        if ($this->topic === NoticeTopic::EventInvitations) {
            return $this->topic->allowed($user) && EventInvitation::pendingFor($user)
                ->whereKey($this->details['context']['invite'])->exists();
        }

        if ($this->topic === NoticeTopic::EventReminders) {
            return $this->topic->allowed($user) && EventReminders::current($user, $this->details['context'], $forDelivery);
        }

        if ($this->topic === NoticeTopic::HiringEvents) {
            $context = $this->details['context'];
            $event = HiringEvent::publicPage()->find($parameters['id']);

            return $event && $this->topic->allowed($user)
                && (bool) $event->cancelled_at === ($context['action'] === 'cancelled')
                && $event->registrations()->eligibleFor($event)->where('user_id', $user->id)
                    ->whereKey($context['entry'])->where('status', '!=', 'cancelled')
                    ->when($forDelivery, fn ($q) => $q->where('version', $context['version']))->exists();
        }

        if ($this->topic === NoticeTopic::Interviews) {
            $context = $this->details['context'];
            if ($this->details['route'] === 'interviews.scorecards.show') {
                $round = Interview::completed()->whereKey($parameters['interview']);

                return isset($context['submitted'])
                    ? $round->ownedBy($user)->whereHas('scorecards', fn ($q) => $q->whereKey($context['submitted'])->whereNotNull('submitted_at'))->exists()
                    : $round->approvedInterviewer($user)->whereDoesntHave('scorecards', fn ($q) => $q
                        ->where('reviewer_id', $user->id)->whereNotNull('submitted_at'))->exists();
            }
            if ($this->details['route'] === 'interviews.calendar.index') {
                return HiringMember::availableTo($user)->recruiters()->whereKey($context['seat'])->exists();
            }
            if ($this->details['route'] === 'interviews.brief') {
                return Interview::assignedTo($user)->whereKey($parameters['interview'])
                    ->where('starts_at', $context['start'])->exists();
            }

            $meeting = Interview::visibleTo($user)->where('revision', $context['revision'])
                ->where(fn ($q) => $q->whereIn('status', ['declined', 'cancelled'])->orWhere('active_until', '>', now()))
                ->find($parameters['interview']);

            if ($meeting?->reschedule_requested_at && ! $meeting->canRescheduleCancellation()) {
                return false;
            }

            return $meeting && (! array_key_exists('seat', $context) || ($meeting->interviewer_id === $context['seat']
                && (bool) $meeting->interviewer_approved_at === $context['approved']));
        }

        return match ($this->topic) {
            NoticeTopic::Prospects => $this->topic->allowed($user)
                && EmployerProspect::due()->whereKey($parameters['prospect'])->where('owner_id', $user->id)
                    ->where('reminder_version', $this->details['context']['version'])->exists(),
            NoticeTopic::HireReminder => NewHireReminders::current($user, $parameters['offer'], $this->details, $forDelivery),
            NoticeTopic::Onboarding => OnboardingReminders::current($user, $this->details['context'], $forDelivery),
            NoticeTopic::Support => SupportTicket::where('reference', $id)->where('user_id', $user->id)->exists(),
            NoticeTopic::SupportQueue => SupportTicket::where('reference', $id)->whereNotNull('verified_at')->exists(),
            NoticeTopic::ContentModeration => ProfileReport::whereKey($this->details['context']['report'])
                ->where('version', $this->details['context']['version'])
                ->whereHas('profile', fn ($q) => $q->where('user_id', $user->id))->exists(),
            NoticeTopic::Disputes => ContentDispute::whereKey($parameters['case'])->where('requester_id', $user->id)
                ->where('version', $this->details['context']['version'])->exists(),
            NoticeTopic::DisputeQueue => ContentDispute::reviewableBy($user)->whereKey($parameters['case'])->whereIn('status', ['open', 'replied'])->exists(),
            NoticeTopic::ProfileReports => ProfileReport::reviewableBy($user)->whereKey($parameters['report'])->whereNull('reviewed_at')->exists(),
            NoticeTopic::MessageReports => MessageReport::reviewableBy($user)->whereKey($parameters['report'])->whereNull('reviewed_at')->exists(),
            NoticeTopic::MessageSafety => match ($this->details['context']['action']) {
                'reviewed' => MessageReport::where('reporter_id', $user->id)->whereKey($this->details['context']['report'])->exists(),
                'pause' => MessageReport::paused()->where('sender_id', $user->id)->whereKey($this->details['context']['report'])->exists(),
                'restore' => ! $user->messagingPauseUntil(),
            },
            NoticeTopic::ApplicationUpdates, NoticeTopic::ApplicantActivity => ApplicationNotices::current(
                $user, $this->topic, $this->details['context'], $forDelivery
            ),
            NoticeTopic::HiringTeam => isset($parameters['entry'])
                ? PipelineEntry::forTeam($user, true)->whereKey($parameters['entry'])->where('assigned_to', $user->id)->exists()
                : HiringMember::availableTo($user)->pending()->whereKey($this->details['context']['invitation'])->exists(),
            NoticeTopic::ApplicantReminder, NoticeTopic::RecruitingEscalation => app(ApplicantReminders::class)->current(
                $user, $this->topic, $parameters['application'], $this->details['context']['event']
            ),
            NoticeTopic::RecruitingDigest => $this->topic->allowed($user),
            NoticeTopic::InterviewDay, NoticeTopic::InterviewHour, NoticeTopic::InterviewResponse, NoticeTopic::RecruitingFollowUp => RecruitingReminders::current($this->topic, $user, $parameters, $this->details['context'], $forDelivery),
            NoticeTopic::Messages => PrivateMessage::threadsFor($user, isset($parameters['question']))
                ->whereKey($parameters['question'] ?? $parameters['contact'])
                ->whereHas('messages', fn ($q) => $q->unreadBy($user)->whereKey($this->details['context']['message_id']))->exists(),
            NoticeTopic::BusinessQueue => $this->topic->allowed($user) && EmployerVerification::reviewableBy($user)
                ->whereKey($parameters['verification'])->exists(),
            NoticeTopic::BusinessIdentity => $this->topic->allowed($user) && EmployerVerification::eligible()
                ->where('owner_id', $user->id)->where('employer_id', $parameters['company'])
                ->whereKey($this->details['context']['verification'])->where('status', $this->details['context']['status'])
                ->when($this->details['context']['status'] === 'approved', fn ($q) => $q->current())->exists(),
            NoticeTopic::CertificationQueue => $this->topic->allowed($user) && CertificationReview::visibleToReviewer($user)->awaitingReview()
                ->whereKey($parameters['review'])->exists(),
            NoticeTopic::CertificationDecision => $this->topic->allowed($user) && $user->certifications()
                ->whereHas('latestReview', fn ($review) => $review->whereKey($this->details['context']['review'])
                    ->whereNotNull('reviewed_at')->whereNull('superseded_at'))->exists(),
            NoticeTopic::Certifications => CandidateCertification::reminderCurrent($user, $this->details['context'], $forDelivery),
            NoticeTopic::JobInvitations => $this->topic->allowed($user) && JobInvitation::receivedBy($user)
                ->whereKey($parameters['invitation'])->where('status', 'pending')->actionable()->exists(),
            NoticeTopic::InvitationResponses => $this->topic->allowed($user) && JobInvitation::sentBy($user)
                ->whereKey($parameters['invitation'])->where('status', $this->details['context']['status'])->exists(),
            NoticeTopic::Inquiries => ContactRequest::receivedBy($user)->find($parameters['request'])?->canAccept() ?? false,
            NoticeTopic::CandidateMatches => app(CandidateSearchAlerts::class)->current($user, $parameters['search'], $parameters['batch']),
            NoticeTopic::InquiryResponses => ContactRequest::sentBy($user)->whereKey($parameters['request'])
                ->where('status', $this->details['context']['status'])->exists(),
            NoticeTopic::InterviewFollowUp => $this->topic->allowed($user) && InterviewPreparation::pendingFor($user)
                ->where('interview_id', $parameters['interview'])->whereNotNull('follow_up_reminded_at')
                ->where('follow_up_version', $this->details['context']['version'])->where('follow_up_at', '<=', now())->exists(),
            NoticeTopic::FollowUp => $user->applications()->active()->whereKey($parameters['id'])
                ->whereDate('follow_up_on', $parameters['date'])->whereNotNull('reminded_at')->exists(),
            NoticeTopic::Billing => $user->employers()->whereKey($parameters['company'])->exists()
                && (! $forDelivery || PlanBilling::where('employer_id', $parameters['company'])->where('user_id', $user->id)
                    ->latest('id')->first()?->only(['id', 'revision']) == $this->details['context']),
            NoticeTopic::Following => Employer::where('profile_slug', $parameters['slug'])->publicCareers()->exists(),
            NoticeTopic::FoundingQueue => Employer::whereKey($parameters['company'])
                ->whereHas('foundingMembership', fn ($q) => $q->where('status', 'pending'))->exists(),
            NoticeTopic::Companies => ! isset($this->details['context']['founding']) || $user->employers()
                ->whereKey($this->details['context']['founding'])
                ->whereHas('foundingMembership', fn ($q) => $q->where('status', $this->details['context']['status']))->exists(),
            NoticeTopic::CompanyQueue => $this->details['route'] === 'admin.schools.index'
                ? TradeSchool::whereKey($parameters['school'])->where('status', 'pending')->exists()
                : Employer::whereKey($id)->where('status', EmployerStatus::Pending)->exists(),
            NoticeTopic::JobQueue => JobListing::where('status', ListingStatus::Pending)->has('employer')
                ->when($this->details['route'] === 'admin.listings.index',
                    fn ($q) => $q->whereNotNull('employer_feed_id'), fn ($q) => $q->whereKey($id))->exists(),
            NoticeTopic::Reports => JobReport::whereKey($parameters['report'] ?? null)->whereNull('reviewed_at')->exists(),
            NoticeTopic::Expiration => ListingMaintenance::current($user, $id, $this->details['context'] ?? []),
            NoticeTopic::Listings => $this->details['route'] === 'employer.feeds.show'
                ? $user->can(EmployerFeed::PERMISSIONS) && EmployerFeed::whereKey($id)
                    ->whereHas('employer', fn ($q) => $q->where('user_id', $user->id))->exists()
                : $user->jobListings()->whereKey($id)->exists(),
            default => true,
        };
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->topic === NoticeTopic::AccountStatus) {
            return (new MailMessage)
                ->subject($this->details['title'].' | Car Business Jobs')
                ->markdown('mail.account-status', ['notice' => $this->details]);
        }

        if ($this->topic === NoticeTopic::AdminDigest) {
            return (new MailMessage)
                ->subject($this->details['title'].' | Car Business Jobs')
                ->action('View weekly digest', route('admin.analytics.weekly', $this->details['parameters']))
                ->markdown('mail.admin-digest', $this->details['digest']);
        }

        if ($this->topic === NoticeTopic::WeeklyPerformance) {
            return (new MailMessage)
                ->subject($this->details['title'].' | Car Business Jobs')
                ->action('View weekly analytics', route('employer.analytics', $this->details['parameters']))
                ->markdown('mail.employer-digest', $this->details['digest']);
        }

        return (new MailMessage)
            ->subject($this->details['title'].' | Car Business Jobs')
            ->action('View details', route($this->details['route'], $this->details['parameters']))
            ->markdown('mail.portal', ['notice' => $this->details, 'topic' => $this->topic->label()]);
    }
}
