<?php

namespace App\Support;

use App\Models\HiringEvent;
use App\Models\PlatformSetting;
use App\Models\User;

final class PortalNavigation
{
    // Installed shortcuts are shared across sign-ins. Resolve their destinations
    // using the current account rather than embedding a role in the manifest.
    public const LAUNCH = [
        'applications' => 'Applications',
        'messages' => 'Messages',
        'interviews' => 'Interviews',
    ];

    /** @return array<string, array{string, string, string}> Keyed links with route, label and icon. */
    public static function destinations(User $user): array
    {
        $candidate = $user->can('candidate-portal');
        $employer = $user->can('employer-portal');
        if (! $user->hasVerifiedEmail() || $user->can('admin.access') || ! ($candidate || $employer)) {
            return [];
        }

        $search = $candidate && $user->can('jobs.view');
        $profile = $candidate && $user->can('profile.own.view');
        $applied = $candidate && $user->can('applications.own.view');
        $listings = $employer && $user->can('jobs.own.view');
        $recruiting = $listings && $user->can('applications.own.view');

        return array_filter([
            'home' => ['dashboard', 'Home', 'home'],
            'saved' => $candidate && $user->can('jobs.saved.view') ? ['candidate.saved', 'Saved', 'bookmark'] : null,
            'applied' => $applied ? ['candidate.submissions.index', 'Applied', 'clipboard-document-check'] : null,
            'candidate-actions' => $applied ? ['candidate.actions.index', $employer ? 'Candidate actions' : 'Action center', 'clipboard-document-list'] : null,
            'actions' => $recruiting && $user->can('applications.own.update') ? ['employer.actions.index', 'Action center', 'clipboard-document-check'] : null,
            'applicants' => $recruiting ? ['employer.applicants.index', 'Applicants', 'inbox'] : null,
            'pipeline' => $recruiting ? ['employer.pipeline.index', 'Pipeline', 'view-columns'] : null,
            'messages' => $user->can('use-messages') ? ['messages.index', 'Messages', 'chat-bubble-left-right'] : null,
            'post' => $employer && $user->can('jobs.own.create') && PlatformSetting::option('posting')
                ? ['employer.listings.create', 'Post a job', 'plus-circle'] : null,
            'search' => $employer && PlatformSetting::option('candidate_directory')
                ? ['employer.search.index', 'Find candidates', 'magnifying-glass'] : null,
            'find' => $search ? ['jobs.index', 'Find jobs', 'magnifying-glass'] : null,
            'matches' => $search ? ['candidate.recommendations.index', 'Job matches', 'sparkles'] : null,
            'alerts' => $candidate && $user->can('job-alerts.own.view') ? ['candidate.alerts.index', 'Job alerts', 'bell-alert'] : null,
            'workspace' => $applied ? ['candidate.applications.board', 'Job workspace', 'view-columns'] : null,
            'insights' => $applied ? ['candidate.insights.index', 'Job search insights', 'chart-bar'] : null,
            'readiness' => $applied && $profile ? ['candidate.applications.readiness', 'Application readiness', 'clipboard-document-check'] : null,
            'hiring-feedback' => $applied && $user->can('applications.own.update') ? ['candidate.hiring-feedback.index', 'Hiring feedback', 'star'] : null,
            'tracker' => $applied ? ['candidate.applications.index', 'Private tracker', 'clipboard-document-list'] : null,
            'interviews' => $user->can('use-interviews') ? ['interviews.index', 'Interviews', 'calendar-days'] : null,
            'hires' => $user->can('use-offers') ? ['hires.index', 'New hire workspace', 'clipboard-document-check'] : null,
            'offers' => $user->can('use-offers') ? ['offers.index', 'Job offers', 'briefcase'] : null,
            'resumes' => $profile ? ['candidate.resumes.index', 'Resumes', 'document-text'] : null,
            'profile' => $profile ? ['candidate.profile.edit', 'Career profile', 'identification'] : null,
            'shortlists' => $employer ? ['employer.shortlists.index', 'Shortlists', 'bookmark'] : null,
            'my-events' => $candidate ? ['candidate.events.index', 'My events', 'ticket'] : null,
            'hiring-events' => $employer && $user->can(HiringEvent::PERMISSIONS) ? ['employer.events.index', 'Hiring events', 'calendar-days'] : null,
            'listings' => $listings ? ['employer.listings.index', 'Job listings', 'briefcase'] : null,
            'marketing' => $listings ? ['employer.campaigns.index', 'Job marketing', 'megaphone'] : null,
            'health' => $listings ? ['employer.listings.health', 'Listing health', 'heart'] : null,
            'analytics' => $listings ? ['employer.analytics', 'Analytics', 'chart-bar'] : null,
            'companies' => $employer && $user->can('company.own.view') ? ['employer.companies.index', 'Companies', 'building-office'] : null,
            'interests' => $applied ? ['candidate.interests.index', 'My interests', 'hand-raised'] : null,
            'candidate-interest' => $recruiting ? ['employer.interests.index', 'Candidate interest', 'hand-raised'] : null,
            'general' => $applied ? ['candidate.general.index', 'General applications', 'inbox'] : null,
            'community' => $recruiting ? ['employer.general.index', 'General applicants', 'user-group'] : null,
            'notifications' => ['notifications.index', 'Notifications', 'bell'],
            'support' => ['support.index', 'Support', 'lifebuoy'],
        ]);
    }
}
