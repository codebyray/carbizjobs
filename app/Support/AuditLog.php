<?php

namespace App\Support;

use App\Enums\SupportRecord;
use App\Models\AdminAuditEvent;
use App\Models\Announcement;
use App\Models\CertificationReview;
use App\Models\ContentDispute;
use App\Models\EarlyAccessInvitation;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Models\EmployerProspect;
use App\Models\EmployerVerification;
use App\Models\ExternalJob;
use App\Models\FeatureIdea;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HiringReviewCase;
use App\Models\InterviewQuestion;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\JobSource;
use App\Models\MarketingCampaign;
use App\Models\MessageReport;
use App\Models\PlatformSetting;
use App\Models\ProfileReport;
use App\Models\ProviderMonth;
use App\Models\SubscriptionPlan;
use App\Models\SupportAutomationSetting;
use App\Models\SupportReply;
use App\Models\SupportTicket;
use App\Models\User;
use Spatie\Permission\Models\Role;

final class AuditLog
{
    public const AUTOMATIC = ['expired', 'ticket-reminder', 'ticket-auto-closed', 'ticket-overdue'];

    public const AREAS = [
        'Early access' => [
            'invite-send' => 'Email invitation issued', 'invite-link' => 'Group link created',
            'invite-approve' => 'Waitlist request approved', 'invite-decline' => 'Waitlist request declined',
            'invite-resend' => 'Invitation reissued', 'invite-revoke' => 'Invitation revoked',
        ],
        'Sign-in support' => [
            'password-reset' => 'Password reset link', 'verification' => 'Verification email',
        ],
        'Account security' => [
            'staff-connected' => 'Staff provider connected', 'staff-disconnected' => 'Staff provider disconnected',
            'session-revoked' => 'Session revoked', 'sessions-revoked' => 'All sessions revoked',
            'two-factor-required' => 'Staff 2FA required', 'two-factor-optional' => 'Staff 2FA made optional',
        ],
        'Accounts' => [
            'suspend' => 'Account suspended', 'ban' => 'Account banned', 'reinstate' => 'Account reinstated',
            'expired' => 'Suspension expired', 'note' => 'Private note added',
        ],
        'Access' => [
            'role-created' => 'Role created', 'role-updated' => 'Role updated',
            'role-deleted' => 'Role deleted', 'roles-assigned' => 'Staff roles changed',
        ],
        'Employer prospects' => [
            'prospect-created' => 'Prospect created', 'prospect-updated' => 'Prospect updated',
            'prospect-contact' => 'Prospect activity recorded', 'prospect-invite' => 'Prospect invitation queued',
            'prospect-follow-up' => 'Prospect follow-up changed',
        ],
        'Campaign spend' => ['campaign-spend' => 'Campaign spend changed'],
        'Campaigns' => [
            'campaign-created' => 'Campaign created', 'campaign-updated' => 'Campaign updated',
            'campaign-link' => 'Campaign link generated',
        ],
        'Founding employers' => [
            'founding-approve' => 'Founding application approved', 'founding-enroll' => 'Founding employer enrolled',
            'founding-decline' => 'Founding application declined', 'founding-revoke' => 'Founding membership revoked',
        ],
        'Subscription plans' => ['plan-created' => 'Plan created', 'plan-updated' => 'Plan updated',
            'plan-granted' => 'Complimentary plan granted', 'plan-revoked' => 'Complimentary plan revoked'],
        'Interview questions' => ['question-create' => 'Practice question created', 'question-update' => 'Practice question updated', 'question-delete' => 'Practice question deleted'],
        'Announcements' => ['announcement-create' => 'Announcement created', 'announcement-update' => 'Announcement updated', 'announcement-delete' => 'Announcement deleted'],
        'Platform settings' => ['platform-settings' => 'Platform settings updated', 'social-provider' => 'Social sign-in provider updated'],
        'Support' => [
            'feature-created' => 'Feature request created', 'feature-updated' => 'Feature request updated',
            'ticket-feature' => 'Related feature request changed',
            'support-rules' => 'Support automations updated', 'ticket-reminder' => 'Requester reminder',
            'ticket-auto-closed' => 'Ticket closed after inactivity', 'ticket-overdue' => 'Overdue support alert',
            'ticket-reply' => 'Support reply sent', 'ticket-note' => 'Internal support note added',
            'ticket-updated' => 'Support ticket updated',
            'ticket-link-user' => 'Related user changed', 'ticket-link-company' => 'Related company changed',
            'ticket-decision' => 'Safety review decision sent', 'ticket-link-report' => 'Related job report changed',
            'ticket-link-job' => 'Related job changed', 'reply-created' => 'Saved reply created',
            'reply-edited' => 'Saved reply edited', 'reply-archived' => 'Saved reply archived', 'reply-restored' => 'Saved reply restored',
        ],
        'Help Center' => [
            'help-article-created' => 'Help article created', 'help-article-updated' => 'Help article updated',
            'help-category-created' => 'Help category created', 'help-category-updated' => 'Help category updated',
        ],
        'Companies' => [
            'school-verified' => 'Trade school verified', 'school-declined' => 'School verification declined', 'school-suspended' => 'School verification suspended',
            'reputation-publish' => 'Hiring ratings published', 'reputation-hide' => 'Hiring ratings put on hold',
            'reputation-restore' => 'Hiring ratings hold lifted',
            'reputation-approve-response' => 'Hiring response approved',
            'reputation-return-response' => 'Hiring response returned for changes',
            'reputation-remove-response' => 'Hiring response removed',
            'rating-case-dismiss' => 'Hiring report dismissed', 'rating-case-uphold' => 'Hiring concern confirmed',
            'rating-case-hold' => 'Hiring ratings held on review', 'rating-case-restore' => 'Hiring ratings restored on review',
            'rating-case-remove' => 'Hiring response removed on review',
            'company-approve' => 'Company approved', 'company-reject' => 'Company changes requested',
            'company-suspend' => 'Company suspended', 'company-reinstate' => 'Company reinstated',
        ],
        'Job listings' => [
            'job-publish' => 'Job published', 'job-reject' => 'Job changes requested', 'job-close' => 'Job closed',
        ],
        'Messaging' => [
            'message-inspected' => 'Reported message viewed', 'message-dismissed' => 'Message report dismissed',
            'message-confirmed' => 'Message violation confirmed', 'message-restricted' => 'Sending paused',
            'message-restored' => 'Sending restored',
        ],
        'Profile reports' => [
            'dispute-waiting' => 'Dispute information requested',
            'dispute-accepted' => 'Dispute accepted',
            'dispute-declined' => 'Dispute declined',
            'dispute-closed' => 'Dispute closed without action',
            'profile-report-reviewed' => 'Profile or portfolio report reviewed',
            'profile-inspected' => 'Reported content inspected',
            'profile-hidden' => 'Reported content hidden',
            'profile-violation' => 'Content violation confirmed',
            'profile-restored' => 'Content hold lifted',
            'profile-corrections' => 'Content corrections requested',
        ],
        'Reports' => ['report-resolved' => 'Report resolved', 'report-dismissed' => 'Report dismissed', 'report-confirmed' => 'Employer violation confirmed'],
        'Business verification' => [
            'business-inspect' => 'Business verification opened',
            'business-document' => 'Business document previewed',
            'business-approved' => 'Employer identity verified',
            'business-declined' => 'Business verification declined',
            'business-revoked' => 'Business verification revoked',
        ],
        'Certification reviews' => [
            'credential-inspect' => 'Certification request opened',
            'credential-preview' => 'Certification document previewed',
            'credential-history' => 'Certification review history opened',
            'credential-approved' => 'Certification document approved',
            'credential-declined' => 'Certification review declined',
            'credential-needs_info' => 'More certification information requested',
        ],
        'Partner feeds' => [
            'employer-feed-approve' => 'Employer feed approved', 'employer-feed-reject' => 'Employer feed rejected',
            'employer-feed-revoke' => 'Employer feed revoked',
            'feed-preview' => 'Feed preview', 'feed-sync' => 'Feed sync', 'feed-enable' => 'Enable feed',
            'feed-pause' => 'Pause feed', 'feed-settings' => 'Provider settings saved',
            'listing-hide' => 'Partner job hidden', 'listing-restore' => 'Partner job restored',
        ],
        'Revenue' => ['feed-revenue' => 'Monthly revenue saved'],
    ];

    public const OUTCOMES = [
        'skipped' => 'No eligible recipient', 'completed' => 'Completed', 'sent' => 'Sent', 'failed' => 'Failed', 'throttled' => 'Rate limited',
        'inactive' => 'Inactive account', 'verified' => 'Already verified', 'pending' => 'Pending',
    ];

    public const TYPES = [
        'business-verification' => EmployerVerification::class,
        'certification-review' => CertificationReview::class,
        'message-report' => MessageReport::class,
        'dispute' => ContentDispute::class,
        'rating-case' => HiringReviewCase::class,
        'profile-report' => ProfileReport::class,
        'prospect' => EmployerProspect::class,
        'campaign' => MarketingCampaign::class,
        'plan' => SubscriptionPlan::class,
        'interview-question' => InterviewQuestion::class,
        'announcement' => Announcement::class,
        'platform' => PlatformSetting::class,
        'automation' => SupportAutomationSetting::class,
        'feature' => FeatureIdea::class,
        'ticket' => SupportTicket::class, 'reply' => SupportReply::class,
        'article' => HelpArticle::class, 'category' => HelpCategory::class,
        'invitation' => EarlyAccessInvitation::class,
        'user' => User::class, 'role' => Role::class, 'company' => Employer::class,
        'job' => JobListing::class, 'report' => JobReport::class, 'feed' => JobSource::class,
        'employer-feed' => EmployerFeed::class,
        'partner-job' => ExternalJob::class, 'statement' => ProviderMonth::class,
    ];

    public static function actions(): array
    {
        return array_merge(...array_values(self::AREAS));
    }

    public static function permittedActions(User $viewer): array
    {
        $result = [];
        foreach (self::AREAS as $area => $actions) {
            $abilities = match ($area) {
                'Early access', 'Sign-in support' => ['users.view', 'users.update'],
                'Account security' => ['users.view', 'users.security'],
                'Accounts' => ['users.view', 'users.moderate'],
                'Access' => ['roles.manage'],
                'Founding employers' => ['subscriptions.manage', 'employers.view'],
                'Subscription plans' => ['subscriptions.manage'],
                'Employer prospects' => ['prospects.manage'],
                'Campaigns' => ['reports.view', 'settings.manage'],
                'Campaign spend' => ['reports.view', 'settings.manage', 'subscriptions.manage'],
                'Platform settings', 'Announcements' => ['settings.manage'],
                'Support' => ['support.manage'],
                'Help Center', 'Interview questions' => ['help.manage'],
                'Companies' => ['employers.view'],
                'Job listings' => ['employers.view', 'jobs.view', 'jobs.moderate'],
                'Business verification' => ['employers.verify'],
                'Certification reviews' => ['certifications.review'],
                'Messaging' => ['messages.moderate'],
                'Profile reports' => ['users.view', 'users.moderate'],
                'Reports' => ['reports.view', 'jobs.moderate'],
                'Partner feeds' => ['settings.manage', 'jobs.moderate'],
                'Revenue' => ['settings.manage', 'jobs.moderate', 'subscriptions.manage'],
            };
            if ($viewer->can($abilities)) {
                $result += $actions;
            }
        }
        if (! $viewer->can('employers.view')) {
            unset($result['plan-granted'], $result['plan-revoked']);
        }

        if (! $viewer->can('users.view')) {
            unset($result['roles-assigned']);
        }

        if (! $viewer->can('settings.manage')) {
            unset($result['support-rules']);
        }

        foreach (SupportRecord::cases() as $type) {
            if (! $type->allowed($viewer)) {
                unset($result['ticket-link-'.$type->value]);
            }
        }

        return array_keys($result);
    }

    public static function describe(AdminAuditEvent $event, array $permitted): array
    {
        $allowed = in_array($event->action, $permitted, true);
        $type = array_search($event->subject_type, self::TYPES, true) ?: 'record';
        $id = $event->subject_id;
        $identifier = str($type)->headline().' '.($id ? '#'.$id : '(configured)');
        $subject = $allowed ? $event->subject : null;
        $name = $allowed ? match ($type) {
            'ticket' => $subject?->number(),
            'user', 'company', 'category', 'plan', 'campaign', 'prospect' => $subject?->name,
            'role' => $event->reference ?? $subject?->name,
            'job', 'partner-job', 'article', 'reply', 'feature', 'announcement', 'interview-question' => $subject?->title,
            'feed', 'statement' => $event->reference,
            default => null,
        } : null;
        $actor = $event->actor?->name ?? (in_array($event->action, self::AUTOMATIC, true) ? 'System' : 'Former administrator');
        $label = self::actions()[$event->action] ?? 'Administrative action';
        $outcome = self::OUTCOMES[$event->outcome] ?? 'Unknown';
        $tone = match ($event->outcome) {
            'completed', 'sent' => 'active',
            'failed' => 'rejected',
            default => 'pending',
        };

        return compact('type', 'identifier', 'name', 'actor', 'label', 'outcome', 'tone', 'allowed');
    }

    public static function link(AdminAuditEvent $event): ?string
    {
        if (in_array($event->subject_type, [JobSource::class, ProviderMonth::class, ExternalJob::class], true)) {
            return isset(config('job-feeds')[$event->reference]) ? route('admin.feeds.show', $event->reference) : null;
        }

        return match (true) {
            $event->subject instanceof EmployerVerification => route('admin.verifications.index', ['status' => 'history', 'verification' => $event->subject_id]),
            $event->subject instanceof EmployerFeed => route('admin.employer-feeds.show', $event->subject_id),
            $event->subject instanceof EmployerProspect => route('admin.prospects.show', $event->subject_id),
            $event->subject instanceof MarketingCampaign => route('admin.analytics.campaigns', ['campaign' => $event->subject_id]),
            $event->subject instanceof SubscriptionPlan => route('admin.plans.edit', $event->subject_id),
            str_starts_with($event->action, 'school-') => route('admin.schools.index', ['company' => $event->subject_id]),
            str_starts_with($event->action, 'founding-') && $event->subject instanceof Employer => route('admin.founding.index', ['company' => $event->subject_id]),
            in_array($event->action, ['plan-granted', 'plan-revoked'], true) && $event->subject instanceof Employer => route('admin.plans.company', $event->subject_id),
            $event->action === 'social-provider' => route('admin.platform.social'),
            $event->subject instanceof InterviewQuestion => route('admin.interview-questions.edit', $event->subject),
            $event->subject instanceof Announcement => route('admin.announcements.edit', $event->subject),
            $event->subject instanceof PlatformSetting => route('admin.platform.edit'),
            $event->subject instanceof SupportAutomationSetting => route('admin.support.automation'),
            $event->subject instanceof SupportReply => route('admin.support.replies').'#reply-'.$event->subject_id,
            $event->subject instanceof FeatureIdea => route('admin.support.features', ['q' => $event->subject->title]),
            $event->subject instanceof SupportTicket => route('admin.support.show', $event->subject),
            $event->subject instanceof HelpArticle => route('admin.help.edit', $event->subject_id),
            $event->subject instanceof HelpCategory => route('admin.help.categories.edit', $event->subject_id),
            $event->subject instanceof EarlyAccessInvitation => route('admin.early-access.index', ['q' => '#'.$event->subject_id]),
            $event->subject instanceof User => route('admin.users.show', $event->subject_id),
            $event->subject instanceof Role => route('admin.roles.show', $event->subject_id),
            $event->subject instanceof Employer => route('admin.companies.show', $event->subject_id),
            $event->subject instanceof JobListing => route('admin.listings.show', $event->subject_id),
            $event->subject instanceof CertificationReview => route('admin.certification-reviews.index', ['review' => $event->subject_id]),
            $event->subject instanceof ContentDispute => route('admin.disputes.index', ['case' => $event->subject_id]),
            $event->subject instanceof ProfileReport => route('admin.profile-reports.index', ['report' => $event->subject_id]),
            $event->subject instanceof MessageReport => route('admin.message-reports.index', ['report' => $event->subject_id]),
            $event->subject instanceof JobReport => route('admin.reports.index', ['report' => $event->subject_id]),
            default => null,
        };
    }
}
