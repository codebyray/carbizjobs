@php
    $user = auth()->user();
    $candidate = $user->can('candidate-portal');
    $employer = $user->can('employer-portal');
    $dashboard = $user->dashboardRoute();
    $accountRole = match (true) {
        $dashboard === 'admin.dashboard' => 'Admin',
        $user->hasRole('employer') => 'Employer',
        $user->hasRole('candidate') => 'Candidate',
        default => 'Account',
    };
    $pageName = request()->routeIs('dashboard', 'admin.dashboard') ? 'Dashboard' : ($title ?? 'Settings');
    $memberPortal = ($candidate || $employer) && $user->hasVerifiedEmail() && $dashboard === 'dashboard';
    $installable = $memberPortal && config('fortify.domain') === request()->getHost();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="portal min-h-screen" @if ($installable) data-portal-app @endif>
        <flux:sidebar sticky collapsible="mobile" class="portal-sidebar" data-sidebar-user="{{ $user->getKey() }}">
            <flux:sidebar.header>
                <a href="{{ route($dashboard) }}" class="min-w-0">
                    <img src="{{ asset('images/logo_white.png') }}" alt="Car Business Jobs" width="196" height="28">
                </a>
                <flux:sidebar.collapse class="lg:hidden text-white!" />
            </flux:sidebar.header>

            <nav aria-label="Main navigation">
                <div class="portal-nav-group">
                    <flux:sidebar.item icon="squares-2x2" :href="route($dashboard)" :current="request()->routeIs($dashboard)">
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @if ($user->can(['admin.access', 'reports.view']))
                        <flux:sidebar.item icon="chart-bar" :href="route('admin.analytics')" :current="request()->routeIs('admin.analytics', 'admin.analytics.*')">Analytics</flux:sidebar.item>
                    @endif
                    @can('viewHorizon')
                        <flux:sidebar.item icon="queue-list" icon:trailing="arrow-up-right" :href="route('horizon.index')" :current="false" target="_blank" rel="noopener">Horizon</flux:sidebar.item>
                    @endcan
                    @if ($employer)
                        @can('jobs.own.view')
                            <flux:sidebar.item icon="chart-bar" :href="route('employer.analytics')" :current="request()->routeIs('employer.analytics', 'employer.analytics.*')">{{ $accountRole === 'Admin' ? 'Hiring analytics' : 'Analytics' }}</flux:sidebar.item>
                            <flux:sidebar.item icon="briefcase" :href="route('employer.listings.index')" :current="request()->routeIs('employer.listings.index', 'employer.listings.show', 'employer.listings.edit')">Job listings</flux:sidebar.item>
                            <flux:sidebar.item icon="heart" :href="route('employer.listings.health')" :current="request()->routeIs('employer.listings.health')">Listing health</flux:sidebar.item>
                            @if ($user->can(\App\Models\HiringEvent::PERMISSIONS))
                                <flux:sidebar.item icon="calendar-days" :href="route('employer.events.index')" :current="request()->routeIs('employer.events.*')">Hiring events</flux:sidebar.item>
                            @endif
                            <flux:sidebar.item icon="megaphone" :href="route('employer.campaigns.index')" :current="request()->routeIs('employer.campaigns.*')">Job marketing</flux:sidebar.item>
                        @endcan
                        @if ($user->can('jobs.own.create') && \App\Models\PlatformSetting::option('posting'))
                            <flux:sidebar.item icon="plus-circle" :href="route('employer.listings.create')" :current="request()->routeIs('employer.listings.create')">Post a job</flux:sidebar.item>
                        @endif
                        @can('jobs.own.create')
                            <flux:sidebar.item icon="document-text" :href="route('employer.templates.index')" :current="request()->routeIs('employer.templates.*')">Job templates</flux:sidebar.item>
                        @endcan
                        @if ($user->can(['jobs.own.create', 'jobs.own.view']))
                            <flux:sidebar.item icon="arrow-up-tray" :href="route('employer.imports.index')" :current="request()->routeIs('employer.imports.*')">Import jobs</flux:sidebar.item>
                            @if ($user->can(\App\Models\EmployerFeed::PERMISSIONS))
                                <flux:sidebar.item icon="rss" :href="route('employer.feeds.index')" :current="request()->routeIs('employer.feeds.*')">Job feeds</flux:sidebar.item>
                            @endif
                        @endif
                    @endif
                </div>

                @can('admin.access')
                    <div class="portal-nav-group">
                        <h2>Administration</h2>
                        <x-portal.nav-section label="Job board" icon="briefcase" :expanded="request()->routeIs('admin.dashboard', 'admin.listings.*', 'admin.companies.*', 'admin.schools.*', 'admin.feeds.*', 'admin.employer-feeds.*')">
                            @if ($user->can(['employers.view', 'jobs.moderate', 'jobs.view']))
                                <flux:sidebar.item :href="route('admin.listings.index')" :current="request()->routeIs('admin.listings.*')">Review jobs</flux:sidebar.item>
                            @endif
                            @can('employers.view')
                                <flux:sidebar.item :href="route('admin.companies.index')" :current="request()->routeIs('admin.companies.*')">Companies</flux:sidebar.item>
                                <flux:sidebar.item :href="route('admin.schools.index')" :current="request()->routeIs('admin.schools.*')">Trade schools</flux:sidebar.item>
                            @endcan
                            @if ($user->can(['settings.manage', 'jobs.moderate']))
                                <flux:sidebar.item :href="route('admin.feeds.index')" :current="request()->routeIs('admin.feeds.*')">Partner feeds</flux:sidebar.item>
                                <flux:sidebar.item :href="route('admin.employer-feeds.index')" :current="request()->routeIs('admin.employer-feeds.*')">Employer feeds</flux:sidebar.item>
                            @endif
                        </x-portal.nav-section>
                        <x-portal.nav-section label="Users & access" icon="users" :expanded="request()->routeIs('admin.users.*', 'admin.roles.*', 'admin.prospects.*', 'admin.early-access.*', 'admin.referrals.*')">
                            @can('users.view')
                                <flux:sidebar.item :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')">Users</flux:sidebar.item>
                            @endcan
                            @can('prospects.manage')
                                <flux:sidebar.item :href="route('admin.prospects.index')" :current="request()->routeIs('admin.prospects.*')">Employer prospects</flux:sidebar.item>
                            @endcan
                            @if ($user->can(['users.view', 'users.update']))
                                <flux:sidebar.item :href="route('admin.early-access.index')" :current="request()->routeIs('admin.early-access.*')">Early access</flux:sidebar.item>
                            @endif
                            @can('reports.view')
                                <flux:sidebar.item :href="route('admin.referrals.index')" :current="request()->routeIs('admin.referrals.*')">Referrals</flux:sidebar.item>
                            @endcan
                            @can('roles.manage')
                                <flux:sidebar.item :href="route('admin.roles.index')" :current="request()->routeIs('admin.roles.*')">Roles &amp; permissions</flux:sidebar.item>
                            @endcan
                        </x-portal.nav-section>
                        <x-portal.nav-section label="Moderation" icon="shield-check" :expanded="request()->routeIs('admin.reports.*', 'admin.disputes.*', 'admin.profile-reports.*', 'admin.message-reports.*', 'admin.verifications.*', 'admin.certification-reviews.*')">
                            @can('employers.verify')
                                <flux:sidebar.item :href="route('admin.verifications.index')" :current="request()->routeIs('admin.verifications.*')">Business verification</flux:sidebar.item>
                            @endcan
                            @can('certifications.review')
                                <flux:sidebar.item :href="route('admin.certification-reviews.index')" :current="request()->routeIs('admin.certification-reviews.*')">Certification reviews</flux:sidebar.item>
                            @endcan
                            @if ($user->can(['reports.view', 'jobs.moderate']))
                                <flux:sidebar.item :href="route('admin.reports.index')" :current="request()->routeIs('admin.reports.*')">Reported jobs</flux:sidebar.item>
                            @endif
                            @if ($user->can(['users.view', 'users.moderate']))
                                <flux:sidebar.item :href="route('admin.profile-reports.index')" :current="request()->routeIs('admin.profile-reports.*')">Content moderation</flux:sidebar.item>
                                <flux:sidebar.item :href="route('admin.disputes.index')" :current="request()->routeIs('admin.disputes.*')">Disputes &amp; appeals</flux:sidebar.item>
                            @endif
                            @can('messages.moderate')
                                <flux:sidebar.item :href="route('admin.message-reports.index')" :current="request()->routeIs('admin.message-reports.*')">Message reports</flux:sidebar.item>
                            @endcan
                        </x-portal.nav-section>
                        <x-portal.nav-section label="Support" icon="lifebuoy" :expanded="request()->routeIs('admin.support.*', 'admin.help.*', 'admin.interview-questions.*')">
                            @can('support.manage')
                                @php($feedbackQueue = request()->routeIs('admin.support.features') || (request()->routeIs('admin.support.index') && request('queue') === 'feedback'))
                                <flux:sidebar.item :href="route('admin.support.index')" :current="request()->routeIs('admin.support.*') && ! $feedbackQueue">Support queue</flux:sidebar.item>
                                <flux:sidebar.item :href="route('admin.support.index', ['queue' => 'feedback'])" :current="$feedbackQueue">Feedback &amp; ideas</flux:sidebar.item>
                            @endcan
                            @can('help.manage')
                                <flux:sidebar.item :href="route('admin.help.index')" :current="request()->routeIs('admin.help.*')">Help articles</flux:sidebar.item>
                                <flux:sidebar.item :href="route('admin.interview-questions.index')" :current="request()->routeIs('admin.interview-questions.*')">Interview questions</flux:sidebar.item>
                            @endcan
                        </x-portal.nav-section>
                        @can('subscriptions.manage')
                            <x-portal.nav-section label="Billing" icon="credit-card" :expanded="request()->routeIs('admin.plans.*', 'admin.orders.*', 'admin.founding.*')">
                                <flux:sidebar.item :href="route('admin.plans.index')" :current="request()->routeIs('admin.plans.*')">Subscription plans</flux:sidebar.item>
                                @can('employers.view')
                                    <flux:sidebar.item :href="route('admin.founding.index')" :current="request()->routeIs('admin.founding.*')">Founding employers</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item :href="route('admin.orders.index')" :current="request()->routeIs('admin.orders.*')">Upgrade orders</flux:sidebar.item>
                            </x-portal.nav-section>
                        @endcan
                        <x-portal.nav-section label="System" icon="cog-6-tooth" :expanded="request()->routeIs('admin.platform.*', 'admin.announcements.*', 'admin.audit.*', 'admin.launch')">
                            @can('settings.manage')
                                @can('reports.view')
                                    <flux:sidebar.item :href="route('admin.launch')" :current="request()->routeIs('admin.launch')">Launch readiness</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item :href="route('admin.platform.edit')" :current="request()->routeIs('admin.platform.edit')">Platform settings</flux:sidebar.item>
                                <flux:sidebar.item :href="route('admin.announcements.index')" :current="request()->routeIs('admin.announcements.*')">Announcements</flux:sidebar.item>
                                <flux:sidebar.item :href="route('admin.platform.social')" :current="request()->routeIs('admin.platform.social')">Social sign-in</flux:sidebar.item>
                            @endcan
                            @can('audit.view')
                                <flux:sidebar.item :href="route('admin.audit.index')" :current="request()->routeIs('admin.audit.*')">Audit log</flux:sidebar.item>
                            @endcan
                        </x-portal.nav-section>
                    </div>
                @endcan

                @if ($candidate)
                    <div class="portal-nav-group">
                        <h2>Candidate</h2>
                        <flux:sidebar.item icon="calendar-days" :href="route('candidate.events.index')" :current="request()->routeIs('candidate.events.*')">My events</flux:sidebar.item>
                        <x-portal.nav-section label="Job search" icon="magnifying-glass" :expanded="request()->routeIs('dashboard', 'candidate.recommendations.*', 'candidate.employers.*', 'candidate.skills-gap', 'candidate.saved', 'candidate.following.*', 'candidate.alerts.*')">
                            @can('jobs.view')
                                <flux:sidebar.item :href="route('candidate.recommendations.index')" :current="request()->routeIs('candidate.recommendations.*')">Recommended jobs</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.employers.index')" :current="request()->routeIs('candidate.employers.index')">Employer matches</flux:sidebar.item>
                                @can('jobs.saved.view')
                                    <flux:sidebar.item :href="route('candidate.employers.saved')" :current="request()->routeIs('candidate.employers.saved')">Saved employers</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item :href="route('candidate.skills-gap')" :current="request()->routeIs('candidate.skills-gap')">Skills gap</flux:sidebar.item>
                            @endcan
                            @can('jobs.saved.view')
                                <flux:sidebar.item :href="route('candidate.saved')" :current="request()->routeIs('candidate.saved')">Saved jobs</flux:sidebar.item>
                            @endcan
                            @can('job-alerts.own.view')
                                <flux:sidebar.item :href="route('candidate.following.index')" :current="request()->routeIs('candidate.following.*')">Following</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.alerts.index')" :current="request()->routeIs('candidate.alerts.*')">Job alerts</flux:sidebar.item>
                            @endcan
                        </x-portal.nav-section>
                        @can('applications.own.view')
                            <x-portal.nav-section label="Applications" icon="clipboard-document-list" :expanded="request()->routeIs('candidate.actions.*', 'candidate.insights.*', 'candidate.hiring-feedback.*', 'candidate.interests.*', 'candidate.general.*', 'candidate.submissions.*', 'candidate.applications.*', 'interviews.*', 'offers.*', 'hires.*')">
                                <flux:sidebar.item :href="route('candidate.actions.index')" :current="request()->routeIs('candidate.actions.*')">{{ $employer ? 'Candidate actions' : 'Action center' }}</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.applications.board')" :current="request()->routeIs('candidate.applications.board')">Job workspace</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.insights.index')" :current="request()->routeIs('candidate.insights.*')">Job search insights</flux:sidebar.item>
                                @can('profile.own.view')
                                    <flux:sidebar.item :href="route('candidate.applications.readiness')" :current="request()->routeIs('candidate.applications.readiness')">Application readiness</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item :href="route('candidate.submissions.index')" :current="request()->routeIs('candidate.submissions.*')">Submitted applications</flux:sidebar.item>
                                @can('applications.own.update')
                                    <flux:sidebar.item :href="route('candidate.hiring-feedback.index')" :current="request()->routeIs('candidate.hiring-feedback.*')">Hiring feedback</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item :href="route('candidate.general.index')" :current="request()->routeIs('candidate.general.*')">General applications</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.interests.index')" :current="request()->routeIs('candidate.interests.*')">My interests</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.applications.index')" :current="request()->routeIs('candidate.applications.*') && ! request()->routeIs('candidate.applications.board', 'candidate.applications.readiness')">Private tracker</flux:sidebar.item>
                                @include('layouts.app.interview-links')
                            </x-portal.nav-section>
                        @endcan
                        @can('profile.own.view')
                            <x-portal.nav-section label="Profile & resumes" icon="identification" :expanded="request()->routeIs('candidate.profile.*', 'candidate.privacy.*', 'candidate.portfolio.*', 'candidate.endorsements.*', 'candidate.references.*', 'candidate.resumes.*', 'candidate.letters.*', 'candidate.certifications.*', 'candidate.development.*')">
                                <flux:sidebar.item :href="route('candidate.profile.edit')" :current="request()->routeIs('candidate.profile.*')">Professional profile</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.privacy.index')" :current="request()->routeIs('candidate.privacy.*')">Privacy center</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.portfolio.index')" :current="request()->routeIs('candidate.portfolio.*')">Project portfolio</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.endorsements.index')" :current="request()->routeIs('candidate.endorsements.*')">Skill endorsements</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.references.index')" :current="request()->routeIs('candidate.references.*')">Professional references</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.development.index')" :current="request()->routeIs('candidate.development.*')">Career development</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.certifications.index')" :current="request()->routeIs('candidate.certifications.*')">Certifications</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.resumes.index')" :current="request()->routeIs('candidate.resumes.index')">My resumes</flux:sidebar.item>
                                <flux:sidebar.item :href="route('candidate.letters.index')" :current="request()->routeIs('candidate.letters.*')">Cover letters</flux:sidebar.item>
                                @can('jobs.view')
                                    <flux:sidebar.item :href="route('candidate.resumes.match')" :current="request()->routeIs('candidate.resumes.match')">Resume match</flux:sidebar.item>
                                @endcan
                                @can('profile.own.update')
                                    <flux:sidebar.item :href="route('candidate.resumes.builder')" :current="request()->routeIs('candidate.resumes.builder')">Resume builder</flux:sidebar.item>
                                @endcan
                            </x-portal.nav-section>
                        @endcan
                    </div>
                @endif

                @if ($employer)
                    <div class="portal-nav-group">
                        <h2>Hiring</h2>
                        @if ($user->can(['jobs.own.view', 'applications.own.view']))
                            <x-portal.nav-section label="Recruiting" icon="view-columns" :expanded="request()->routeIs('dashboard', 'employer.actions.*', 'employer.interests.*', 'employer.general.*', 'employer.applicants.*', 'employer.finalists.*', 'employer.pipeline.*') || (! $candidate && request()->routeIs('interviews.*', 'offers.*', 'hires.*'))">
                                @can('applications.own.update')
                                    <flux:sidebar.item :href="route('employer.actions.index')" :current="request()->routeIs('employer.actions.*')">Action center</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item :href="route('employer.applicants.index')" :current="request()->routeIs('employer.applicants.*')">Applicants</flux:sidebar.item>
                                <flux:sidebar.item :href="route('employer.general.index')" :current="request()->routeIs('employer.general.*')">General applications</flux:sidebar.item>
                                <flux:sidebar.item :href="route('employer.interests.index')" :current="request()->routeIs('employer.interests.*')">Candidate interest</flux:sidebar.item>
                                @can('applications.own.update')
                                    <flux:sidebar.item :href="route('employer.finalists.index')" :current="request()->routeIs('employer.finalists.*')">Finalists</flux:sidebar.item>
                                @endcan
                                <flux:sidebar.item :href="route('employer.pipeline.index')" :current="request()->routeIs('employer.pipeline.*')">Recruiting pipeline</flux:sidebar.item>
                                @unless ($candidate)
                                    @include('layouts.app.interview-links')
                                @endunless
                            </x-portal.nav-section>
                        @endif
                        <x-portal.nav-section label="Find candidates" icon="magnifying-glass" :expanded="request()->routeIs('employer.search.*', 'employer.shortlists.*', 'employer.pools.*', 'employer.invitations.*', 'employer.contacts.*', 'employer.endorsements.*', 'employer.references.*')">
                            @if (\App\Models\PlatformSetting::option('candidate_directory'))
                                <flux:sidebar.item :href="route('employer.search.index')" :current="request()->routeIs('employer.search.*') && !request()->routeIs('employer.search.recommendations')">Candidate search</flux:sidebar.item>
                                @can('jobs.own.view')
                                    <flux:sidebar.item :href="route('employer.search.recommendations')" :current="request()->routeIs('employer.search.recommendations')">Suggested candidates</flux:sidebar.item>
                                @endcan
                            @endif
                            <flux:sidebar.item :href="route('employer.shortlists.index')" :current="request()->routeIs('employer.shortlists.*')">Candidate shortlists</flux:sidebar.item>
                            @if ($user->can(['jobs.own.view', 'applications.own.view']))
                                <flux:sidebar.item :href="route('employer.pools.index')" :current="request()->routeIs('employer.pools.*')">Talent pools</flux:sidebar.item>
                            @endif
                            @if ($user->can(\App\Models\JobInvitation::PERMISSIONS))
                                <flux:sidebar.item :href="route('employer.invitations.index')" :current="request()->routeIs('employer.invitations.*')">Job invitations</flux:sidebar.item>
                            @endif
                            <flux:sidebar.item :href="route('employer.contacts.index')" :current="request()->routeIs('employer.contacts.*')">Sent requests</flux:sidebar.item>
                            <flux:sidebar.item :href="route('employer.endorsements.index')" :current="request()->routeIs('employer.endorsements.*')">Endorsement requests</flux:sidebar.item>
                            <flux:sidebar.item :href="route('employer.references.index')" :current="request()->routeIs('employer.references.*')">Shared references</flux:sidebar.item>
                        </x-portal.nav-section>
                        <x-portal.nav-section label="Companies & teams" icon="building-office" :expanded="request()->routeIs('employer.companies.*', 'employer.schools.*', 'employer.teams.*')">
                            @can('company.own.view')
                                <flux:sidebar.item :href="route('employer.companies.index')" :current="request()->routeIs('employer.companies.*')">Companies</flux:sidebar.item>
                                @can('company.own.update')
                                    <flux:sidebar.item :href="route('employer.schools.index')" :current="request()->routeIs('employer.schools.*')">School partnerships</flux:sidebar.item>
                                @endcan
                            @endcan
                            @if ($user->can(['jobs.own.view', 'applications.own.view']))
                                <flux:sidebar.item :href="route('employer.teams.index')" :current="request()->routeIs('employer.teams.*')">Hiring teams</flux:sidebar.item>
                            @endif
                        </x-portal.nav-section>
                        <x-portal.nav-section label="Billing" icon="credit-card" :expanded="request()->routeIs('employer.plan', 'employer.orders.*')">
                            @if ($user->can(['subscription.own.view', 'company.own.view']))
                                <flux:sidebar.item :href="route('employer.plan')" :current="request()->routeIs('employer.plan')">Plan and usage</flux:sidebar.item>
                            @endif
                            <flux:sidebar.item :href="route('employer.orders.index')" :current="request()->routeIs('employer.orders.*')">Upgrade orders</flux:sidebar.item>
                        </x-portal.nav-section>
                    </div>
                @endif

                @if ($user->hasVerifiedEmail())
                    <div class="portal-nav-group">
                        <h2>Account</h2>
                        @if ($candidate && $user->can('profile.own.view'))
                            <flux:sidebar.item icon="envelope" :href="route('candidate.invitations.index')" :current="request()->routeIs('candidate.invitations.*')">Job invitations</flux:sidebar.item>
                            <flux:sidebar.item icon="inbox" :href="route('candidate.contacts.index')" :current="request()->routeIs('candidate.contacts.*')">Contact requests</flux:sidebar.item>
                        @endif
                        @can('use-messages')
                            @php($unreadThreads = \App\Services\PortalInbox::unreadThreads($user))
                            <flux:sidebar.item icon="chat-bubble-left-right" :href="route('messages.index')" :current="request()->routeIs('messages.*')">
                                Messages
                                <span data-thread-badge class="contents">
                                    @if ($unreadThreads)
                                        <span class="ms-1 inline-block rounded-full bg-white px-2 text-xs text-blue-800" data-unread-threads>{{ $unreadThreads }}<span class="sr-only"> unread conversations</span></span>
                                    @endif
                                </span>
                            </flux:sidebar.item>
                        @endcan
                        @can('share-referrals')
                            <flux:sidebar.item icon="link" :href="route('referrals.index')" :current="request()->routeIs('referrals.*')">Referrals</flux:sidebar.item>
                        @endcan
                        <flux:sidebar.item icon="lifebuoy" :href="route('support.index')" :current="request()->routeIs('support.*')">My support requests</flux:sidebar.item>
                        <flux:sidebar.item icon="scale" :href="route('disputes.index')" :current="request()->routeIs('disputes.*')">My disputes &amp; appeals</flux:sidebar.item>
                        @can('view-announcements')
                            @php($unreadAnnouncements = \App\Models\Announcement::visibleTo($user)->unreadFor($user)->count())
                            <flux:sidebar.item icon="megaphone" :href="route('announcements.index')" :current="request()->routeIs('announcements.*')">
                                Announcements
                                <span data-announcement-badge @if (!$unreadAnnouncements) hidden @endif class="ms-1 rounded-full bg-white px-2 text-xs text-blue-800"><span data-announcement-number>{{ $unreadAnnouncements }}</span><span class="sr-only"> unread announcements</span></span>
                            </flux:sidebar.item>
                        @endcan
                        <flux:sidebar.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.*')">Notifications</flux:sidebar.item>
                    </div>
                @endif
            </nav>
            <div class="portal-board-link portal-nav-group">
                <flux:sidebar.item icon="question-mark-circle" icon:trailing="arrow-up-right" :href="route('help.index')" :current="false">Help Center</flux:sidebar.item>
                @if ($candidate)
                    <flux:sidebar.item icon="map" icon:trailing="arrow-up-right" :href="route('careers.index')" :current="false">Career paths</flux:sidebar.item>
                    <flux:sidebar.item icon="academic-cap" icon:trailing="arrow-up-right" :href="route('training.index')" :current="false">Training &amp; education</flux:sidebar.item>
                    <flux:sidebar.item icon="building-office" icon:trailing="arrow-up-right" :href="route('companies.index')" :current="false">Browse companies</flux:sidebar.item>
                @endif
                @if ($employer && \App\Models\PlatformSetting::option('candidate_directory'))
                    <flux:sidebar.item icon="users" icon:trailing="arrow-up-right" :href="route('candidates.index')" :current="false">Browse candidates</flux:sidebar.item>
                @endif
                <flux:sidebar.item icon="briefcase" icon:trailing="arrow-up-right" :href="route('jobs.index')" :current="false">Find jobs</flux:sidebar.item>
            </div>
        </flux:sidebar>

        <flux:header class="portal-topbar sticky top-0 z-10! gap-2" data-test="portal-topbar">
            <x-environment-banner/>
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" aria-label="Open navigation" />
            <div class="portal-context">
                <span class="portal-page truncate font-semibold" data-test="portal-page">{{ $pageName }}</span>
                <span class="portal-role">{{ $accountRole === 'Admin' ? 'Internal' : $accountRole }}</span>
            </div>
            <div class="ms-auto flex shrink-0 items-center gap-1.5">
                @if ($user->hasVerifiedEmail())
                    <button type="button" class="feedback-trigger" data-feedback-open aria-label="Send feedback" aria-haspopup="dialog" title="Send feedback">
                        <flux:icon.chat-bubble-left-ellipsis class="size-4"/><span>Feedback</span>
                    </button>
                    @if (isset($unreadAnnouncements))
                        <flux:button variant="ghost" square size="sm" class="relative cursor-pointer" data-test="announcement-button"
                            title="Announcements" aria-label="Announcements, {{ $unreadAnnouncements }} unread" aria-haspopup="dialog" aria-controls="announcement-panel">
                            <x-portal.inbox-icon icon="megaphone" :count="$unreadAnnouncements"/>
                        </flux:button>
                    @elseif ($user->can(['admin.access', 'settings.manage']))
                        <flux:button variant="ghost" square size="sm" :href="route('admin.announcements.index')" title="Manage announcements" aria-label="Manage announcements">
                            <flux:icon.megaphone class="size-5 -rotate-12"/>
                        </flux:button>
                    @endif
                    <x-notification-bell />
                @endif
                <x-appearance-selector />
                <x-desktop-user-menu :role="$accountRole" :installable="$installable" />
            </div>
            @if ($memberPortal)
                <x-portal.app-status :installable="$installable" />
            @endif
        </flux:header>

        @isset($unreadAnnouncements)
            <dialog id="announcement-panel" class="announcement-panel" aria-label="Announcements"
                data-url="{{ route('announcements.panel') }}">
                <button type="button" class="announcement-close" aria-label="Close announcements" autofocus><flux:icon.x-mark class="size-5"/></button>
                <header>
                    <span class="announcement-emblem"><flux:icon.megaphone class="size-6 -rotate-12" variant="solid"/></span>
                    <div>
                        <h2>Announcements</h2>
                        <p>Updates from Car Business Jobs</p>
                    </div>
                </header>
                <div data-panel-content></div>
                <div role="status" class="announcement-progress"></div>
            </dialog>
        @endisset

        {{ $slot }}

        @if ($memberPortal)
            @php($liveChannel = \App\Events\PortalChanged::channel($user))
            <div hidden data-live-portal data-channel="{{ $liveChannel }}" data-state="{{ route('live.state', $liveChannel) }}"
                @if (\App\Events\PortalChanged::enabled())
                    data-auth="{{ route('live.authorize') }}" data-key="{{ config('broadcasting.connections.reverb.key') }}"
                    data-host="{{ config('broadcasting.connections.reverb.options.host') }}"
                    data-port="{{ config('broadcasting.connections.reverb.options.port') }}"
                    data-scheme="{{ config('broadcasting.connections.reverb.options.scheme') }}"
                @endif></div>
            <x-portal.mobile-navigation :links="\App\Support\PortalNavigation::destinations($user)" :employer="$employer" :unread="$unreadThreads ?? 0" />
        @endif

        @if ($user->hasVerifiedEmail())
            <x-board.feedback :endpoint="request()->routeIs('admin.*') ? 'admin.feedback' : 'support.feedback'"/>
        @endif
        @if ($installable)
            <x-portal-install />
        @endif
        @fluxScripts
    </body>
</html>
