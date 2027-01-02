<?php

namespace App\Enums;

use App\Models\HiringEvent;
use App\Models\JobInvitation;
use App\Models\User;
use App\Services\EmployerActions;

enum NoticeTopic: string
{
    case Support = 'support';
    case SupportQueue = 'support_queue';
    case Security = 'security';
    case AccountStatus = 'account_status';
    case Onboarding = 'onboarding';
    case Companies = 'companies';
    case Listings = 'listings';
    case Expiration = 'expiration';
    case WeeklyPerformance = 'weekly_performance';
    case Upgrades = 'upgrades';
    case Billing = 'subscription_billing';
    case ApplicationUpdates = 'application_updates';
    case ApplicantActivity = 'applicant_activity';
    case FollowUp = 'application_follow_up';
    case ContentModeration = 'content_moderation';
    case Disputes = 'content_disputes';
    case DisputeQueue = 'content_dispute_queue';
    case ProfileReports = 'profile_reports';
    case MessageReports = 'message_reports';
    case MessageSafety = 'message_safety';
    case InterviewFollowUp = 'interview_follow_up';
    case InterviewDay = 'interview_day';
    case InterviewHour = 'interview_hour';
    case InterviewResponse = 'interview_response';
    case HiringTeam = 'hiring_team';
    case ApplicantReminder = 'applicant_reminder';
    case RecruitingEscalation = 'recruiting_escalation';
    case RecruitingDigest = 'recruiting_digest';
    case RecruitingFollowUp = 'recruiting_follow_up';
    case Offers = 'job_offers';
    case HireReminder = 'new_hire_reminders';
    case EventInvitations = 'event_invitations';
    case EventReminders = 'event_reminders';
    case HiringEvents = 'hiring_events';
    case Interviews = 'interviews';
    case Messages = 'private_messages';
    case CertificationQueue = 'certification_queue';
    case CertificationDecision = 'certification_decision';
    case Certifications = 'certification_expiry';
    case JobSearchDigest = 'job_search_digest';
    case CareerDigest = 'career_digest';
    case JobInvitations = 'job_invitations';
    case InvitationResponses = 'job_invitation_responses';
    case References = 'professional_references';
    case Endorsements = 'skill_endorsements';
    case Inquiries = 'employer_inquiries';
    case CandidateMatches = 'candidate_matches';
    case InquiryResponses = 'inquiry_responses';
    case Following = 'following';
    case Matches = 'matches';
    case Prospects = 'prospect_follow_up';
    case FoundingQueue = 'founding_queue';
    case BusinessQueue = 'business_queue';
    case BusinessIdentity = 'business_identity';
    case CompanyQueue = 'company_queue';
    case JobQueue = 'job_queue';
    case Reports = 'reports';
    case Payments = 'payments';
    case Feeds = 'feeds';
    case AdminDigest = 'admin_digest';
    case Health = 'platform_health';

    public function label(): string
    {
        return match ($this) {
            self::Support => 'My support requests',
            self::SupportQueue => 'Support team activity',
            self::Security => 'Account security',
            self::AccountStatus => 'Account status',
            self::Onboarding => 'Getting started reminders',
            self::Companies => 'Company decisions',
            self::Listings => 'Job submissions, decisions and feed updates',
            self::Expiration => 'Listing expiration reminders and health checks',
            self::WeeklyPerformance => 'Weekly performance digest',
            self::Billing => 'Subscription payments and renewals',
            self::Upgrades => 'Upgrade receipts, referral credits, refunds and expiration',
            self::ApplicationUpdates => 'Quick Apply and general application updates',
            self::ApplicantActivity => 'New applications, withdrawals and candidate replies',
            self::FollowUp => 'Application follow-up reminders',
            self::ContentModeration => 'Profile and portfolio corrections',
            self::Disputes => 'Disputes and appeals',
            self::DisputeQueue => 'Disputes awaiting moderation',
            self::ProfileReports => 'Profile and portfolio reports',
            self::MessageReports => 'Private message review queue',
            self::MessageSafety => 'Message report decisions and sending limits',
            self::InterviewFollowUp => 'My post-interview follow-ups',
            self::InterviewDay => 'Interview reminders · 24 hours before',
            self::InterviewHour => 'Interview reminders · 1 hour before',
            self::InterviewResponse => 'Unanswered interview invitations',
            self::HiringTeam => 'Hiring team invitations, mentions and assignments',
            self::ApplicantReminder => 'Overdue Quick Apply reviews and responses',
            self::RecruitingEscalation => 'Recruiter delays at companies I own',
            self::RecruitingDigest => 'Weekly outstanding applications',
            self::RecruitingFollowUp => 'Recruiting follow-ups',
            self::Offers => 'Job offers, responses and new hires',
            self::HireReminder => 'New hire start dates, checklists and first-day reminders',
            self::EventInvitations => 'Hiring event invitations',
            self::EventReminders => 'Hiring event reminders and follow-ups',
            self::HiringEvents => 'Hiring event RSVPs, waitlists and changes',
            self::Interviews => 'Interview invitations and schedule changes',
            self::Messages => 'Private messages',
            self::CertificationQueue => 'Certification review queue',
            self::CertificationDecision => 'Certification review decisions',
            self::Certifications => 'Certification expiration reminders',
            self::JobSearchDigest => 'Weekly job search summary',
            self::CareerDigest => 'Monthly career development digest',
            self::JobInvitations => 'Invitations to apply',
            self::InvitationResponses => 'Candidate responses to job invitations',
            self::References => 'Professional references and sharing',
            self::Endorsements => 'Skill endorsement requests and responses',
            self::Inquiries => 'Employer contact requests',
            self::CandidateMatches => 'New and updated candidates in saved searches',
            self::InquiryResponses => 'Candidate responses to contact requests',
            self::Following => 'New jobs at followed employers',
            self::Matches => 'New matches for saved searches',
            self::Prospects => 'Employer prospect follow-ups',
            self::FoundingQueue => 'Founding employer applications',
            self::BusinessQueue => 'Business verification queue',
            self::BusinessIdentity => 'Business verification and renewals',
            self::CompanyQueue => 'Companies awaiting review',
            self::JobQueue => 'Jobs awaiting review',
            self::Reports => 'Reported jobs',
            self::Payments => 'Payments needing attention',
            self::Feeds => 'Feed approvals and sync failures',
            self::AdminDigest => 'Weekly administrator digest',
            self::Health => 'Platform health alerts',
        };
    }

    public function allowed(User $user): bool
    {
        if (! $user->hasVerifiedEmail()) {
            return false;
        }

        if ($this === self::AccountStatus) {
            return true;
        }
        if ($user->status !== UserStatus::Active) {
            return false;
        }

        return match ($this) {
            self::SupportQueue => $user->can(['admin.access', 'support.manage']),
            self::Disputes, self::Support, self::Security => true,
            self::Billing => $user->can(['employer-portal', 'company.own.view', 'subscription.own.view']),
            self::Onboarding => ! $user->can('admin.access') && ($user->can('employer-portal')
                ? $user->can(['company.own.view', 'company.own.update', 'jobs.own.view', 'jobs.own.create', 'jobs.own.update', 'jobs.own.submit'])
                : $user->can(['candidate-portal', 'profile.own.view', 'profile.own.update'])),
            self::Companies => $user->can(['employer-portal', 'company.own.view']),
            self::Listings, self::Expiration, self::WeeklyPerformance => $user->can(['employer-portal', 'jobs.own.view']),
            self::DisputeQueue, self::ProfileReports => $user->can(['admin.access', 'users.view', 'users.moderate']),
            self::MessageReports => $user->can(['admin.access', 'messages.moderate']),
            self::ApplicantReminder, self::RecruitingEscalation, self::RecruitingDigest => EmployerActions::allowed($user),
            self::ApplicantActivity, self::HiringTeam, self::RecruitingFollowUp => $user->can(['employer-portal', 'jobs.own.view', 'applications.own.view']),
            self::Offers => $user->can('use-offers'),
            self::HireReminder => $user->can(['use-offers', 'applications.own.update']),
            self::EventReminders => $user->can('candidate-portal') || $user->can(['employer-portal', ...HiringEvent::PERMISSIONS]),
            self::HiringEvents, self::EventInvitations => $user->can('candidate-portal'),
            self::InterviewDay, self::InterviewHour, self::InterviewResponse, self::Interviews => $user->can('use-interviews'),
            self::References, self::Endorsements, self::MessageSafety, self::Messages => $user->can('use-messages'),
            self::CertificationQueue => $user->can(['admin.access', 'certifications.review']),
            self::InvitationResponses => $user->can(['employer-portal', ...JobInvitation::PERMISSIONS]),
            self::ContentModeration, self::JobInvitations, self::Inquiries, self::CertificationDecision, self::Certifications, self::CareerDigest => $user->can(['candidate-portal', 'profile.own.view']),
            self::CandidateMatches, self::InquiryResponses, self::Upgrades => $user->can('employer-portal'),
            self::InterviewFollowUp => $user->can(['candidate-portal', 'use-interviews']),
            self::JobSearchDigest, self::ApplicationUpdates, self::FollowUp => $user->can(['candidate-portal', 'applications.own.view']),
            self::Matches, self::Following => $user->can(['candidate-portal', 'job-alerts.own.view']),
            self::Prospects => $user->can(['admin.access', 'prospects.manage']),
            self::FoundingQueue => $user->can(['admin.access', 'employers.view', 'subscriptions.manage']),
            self::BusinessQueue => $user->can(['admin.access', 'employers.verify']),
            self::BusinessIdentity => $user->can(['employer-portal', 'company.own.view', 'company.own.update']),
            self::CompanyQueue => $user->can(['admin.access', 'employers.view']),
            self::JobQueue => $user->can(['admin.access', 'employers.view', 'jobs.view', 'jobs.moderate']),
            self::Reports => $user->can(['admin.access', 'jobs.moderate', 'reports.view']),
            self::Payments => $user->can(['admin.access', 'subscriptions.manage']),
            self::AdminDigest => $user->can(['admin.access', 'reports.view']),
            self::Health => $user->can(['admin.access', 'reports.view', 'settings.manage']),
            self::Feeds => $user->can(['admin.access', 'settings.manage', 'jobs.moderate']),
        };
    }

    public function enabled(User $user, string $channel): bool
    {
        if (in_array($this, [self::AccountStatus, self::Security], true)) {
            return true;
        }

        if (in_array($this, [self::JobSearchDigest, self::CareerDigest, self::ApplicantReminder, self::RecruitingEscalation, self::RecruitingDigest], true)) {
            return $user->notification_preferences[$this->value][$channel] ?? false;
        }

        if (in_array($this, [self::Endorsements, self::References], true)) {
            return $user->notification_preferences[$this->value][$channel] ?? ($channel === 'inbox');
        }

        if ($this === self::EventInvitations) {
            return $user->notification_preferences[$this->value][$channel] ?? self::JobInvitations->enabled($user, $channel);
        }

        if ($this === self::EventReminders && $user->can('candidate-portal')) {
            return $user->notification_preferences[$this->value][$channel] ?? self::HiringEvents->enabled($user, $channel);
        }

        if ($this === self::InterviewFollowUp) {
            return $user->notification_preferences[$this->value][$channel] ?? self::FollowUp->enabled($user, $channel);
        }

        if ($this === self::HireReminder) {
            return $user->notification_preferences[$this->value][$channel] ?? self::Offers->enabled($user, $channel);
        }

        if ($this === self::JobInvitations || $this === self::InvitationResponses) {
            $previous = $this === self::JobInvitations ? self::Inquiries : self::InquiryResponses;

            return $user->notification_preferences[$this->value][$channel] ?? $previous->enabled($user, $channel);
        }

        if (in_array($this, [self::InterviewDay, self::InterviewHour, self::InterviewResponse], true)) {
            return $user->notification_preferences[$this->value][$channel] ?? self::Interviews->enabled($user, $channel);
        }

        return $user->notification_preferences[$this->value][$channel] ?? ($this !== self::Health || $channel === 'inbox');
    }

    public static function forUser(User $user, bool $includeRequired = false): array
    {
        return array_filter(self::cases(), fn (self $topic) => ($includeRequired || ! in_array($topic, [self::AccountStatus, self::Security], true)) && $topic->allowed($user));
    }
}
