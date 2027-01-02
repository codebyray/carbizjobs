<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\CertificationReview;
use App\Models\ContentDispute;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobReport;
use App\Models\MessageReport;
use App\Models\ProfileReport;
use App\Models\SupportTicket;
use App\Models\User;

final class AdminDashboard
{
    public function forUser(User $user): array
    {
        $data = [];
        $queues = [];

        if ($user->can('support.manage')) {
            $data['supportCounts'] = SupportTicket::queueCounts($user);
            $data['tickets'] = SupportTicket::whereNotNull('verified_at')
                ->with('assignee:id,name')->latest('verified_at')->latest('id')->limit(5)
                ->get(['id', 'reference', 'subject', 'category', 'feedback_type', 'verified_at',
                    'priority', 'status', 'response_due_at', 'assigned_to']);
        }
        if ($user->can('reports.view')) {
            $data['growth'] = (new PlatformAnalytics(7))->growth();
        }
        if ($user->can('subscriptions.manage')) {
            $data['paymentsToReview'] = JobOrder::whereNotNull('review_reason')->count();
        }

        if ($user->can('employers.view')) {
            $pending = Employer::where('status', EmployerStatus::Pending);
            $data['companyCount'] = $pending->count();
            $data['companies'] = $pending->oldest('updated_at')->oldest('id')->limit(5)->get();
            $data['activeCount'] = Employer::where('status', EmployerStatus::Active)->count();
            $queues[] = ['building-office', 'Companies to review', $data['companyCount'], route('admin.companies.index', ['status' => 'pending'])];
        }
        if ($user->can(['jobs.view', 'jobs.moderate', 'employers.view'])) {
            $pending = JobListing::where('status', ListingStatus::Pending)->has('employer');
            $data['jobCount'] = $pending->count();
            $data['jobs'] = $pending->with('employer')->oldest('submitted_at')->oldest('id')->limit(5)->get();
            $data['liveCount'] = JobListing::visible()->count();
            $data['recentJobs'] = JobListing::visible()->with('employer')->latest('published_at')->latest('id')->limit(5)->get();
            $queues[] = ['clipboard-document-check', 'Jobs to review', $data['jobCount'], route('admin.listings.index', ['status' => 'pending'])];
        }
        if ($user->can(['reports.view', 'jobs.moderate'])) {
            $queues[] = ['flag', 'Reported jobs', JobReport::whereNull('reviewed_at')->count(), route('admin.reports.index')];
        }
        if ($user->can(['users.view', 'users.moderate'])) {
            $reports = ProfileReport::reviewableBy($user);
            $queues[] = ['identification', 'Profile & portfolio reports', (clone $reports)->whereNull('reviewed_at')->whereNull('requested_at')->count(), route('admin.profile-reports.index')];
            $corrections = $reports->pending()->whereNotNull('submitted_at')->count();
            if ($corrections) {
                $queues[] = ['pencil-square', 'Submitted corrections', $corrections, route('admin.profile-reports.index', ['status' => 'submitted'])];
            }
            $queues[] = ['scale', 'Disputes & appeals', ContentDispute::reviewableBy($user)->whereIn('status', ['open', 'replied'])->count(), route('admin.disputes.index')];
        }
        if ($user->can('messages.moderate')) {
            $queues[] = ['chat-bubble-left-right', 'Reported messages', MessageReport::reviewableBy($user)->whereNull('reviewed_at')->count(), route('admin.message-reports.index')];
        }
        if ($user->can('employers.verify')) {
            $queues[] = ['shield-check', 'Business verification', EmployerVerification::reviewableBy($user)->count(), route('admin.verifications.index')];
        }
        if ($user->can('certifications.review')) {
            $queues[] = ['academic-cap', 'Certification reviews', CertificationReview::visibleToReviewer($user)->awaitingReview()->count(), route('admin.certification-reviews.index')];
        }

        // Keep the usual review order within each group, with outstanding work first.
        $data['queues'] = collect($queues)->sortBy(fn ($queue) => $queue[2] === 0);

        return $data;
    }
}
