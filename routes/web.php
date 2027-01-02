<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\CampaignController;
use App\Http\Controllers\Admin\CertificationReviewController;
use App\Http\Controllers\Admin\CompanySubscriptionController;
use App\Http\Controllers\Admin\EmployerReputationController;
use App\Http\Controllers\Admin\EmployerVerificationController;
use App\Http\Controllers\Admin\FeedController;
use App\Http\Controllers\Admin\HelpController;
use App\Http\Controllers\Admin\InterviewQuestionController;
use App\Http\Controllers\Admin\InvitationController;
use App\Http\Controllers\Admin\MessageReviewController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PlatformSettingsController;
use App\Http\Controllers\Admin\ProfileModerationController;
use App\Http\Controllers\Admin\ProspectController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SubscriptionPlanController;
use App\Http\Controllers\Admin\SupportAdminController;
use App\Http\Controllers\Admin\SupportAutomationController;
use App\Http\Controllers\Admin\SupportReplyController;
use App\Http\Controllers\Admin\SupportReportController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ApplicationCommunicationController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\CandidateCertificationController;
use App\Http\Controllers\CandidateController;
use App\Http\Controllers\CandidateDirectoryController;
use App\Http\Controllers\CandidateInterestController;
use App\Http\Controllers\CandidatePrivacyController;
use App\Http\Controllers\CandidateProfileController;
use App\Http\Controllers\CandidateResumeController;
use App\Http\Controllers\CareerDevelopmentController;
use App\Http\Controllers\CareerPathController;
use App\Http\Controllers\CompanyComparisonController;
use App\Http\Controllers\CompanyDirectoryController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\ContactRequestController;
use App\Http\Controllers\ContentDisputeController;
use App\Http\Controllers\CoverLetterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EarlyAccessController;
use App\Http\Controllers\Employer\ActionCenterController;
use App\Http\Controllers\Employer\AnalyticsController;
use App\Http\Controllers\Employer\ApplicantComparisonController;
use App\Http\Controllers\Employer\ApplicantController;
use App\Http\Controllers\Employer\BillingController;
use App\Http\Controllers\Employer\BusinessVerificationController;
use App\Http\Controllers\Employer\CandidateSearchController;
use App\Http\Controllers\Employer\CareerPageController;
use App\Http\Controllers\Employer\CollaborationController;
use App\Http\Controllers\Employer\CompanyController;
use App\Http\Controllers\Employer\DistributionAnalyticsController;
use App\Http\Controllers\Employer\EngagementAnalyticsController;
use App\Http\Controllers\Employer\EventAnalyticsController;
use App\Http\Controllers\Employer\EventDeskController;
use App\Http\Controllers\Employer\EventPromotionController;
use App\Http\Controllers\Employer\FinalistController;
use App\Http\Controllers\Employer\HiringEventController;
use App\Http\Controllers\Employer\HiringResponseController;
use App\Http\Controllers\Employer\HiringTeamController;
use App\Http\Controllers\Employer\JobCampaignController;
use App\Http\Controllers\Employer\JobTemplateController;
use App\Http\Controllers\Employer\JobWidgetController;
use App\Http\Controllers\Employer\ListingController;
use App\Http\Controllers\Employer\ListingHealthController;
use App\Http\Controllers\Employer\ListingImportController;
use App\Http\Controllers\Employer\OrderController;
use App\Http\Controllers\Employer\PipelineController;
use App\Http\Controllers\Employer\PlanController;
use App\Http\Controllers\Employer\RecruiterProfileController;
use App\Http\Controllers\Employer\RecruitingAnalyticsController;
use App\Http\Controllers\Employer\RecruitingRecordController;
use App\Http\Controllers\Employer\SchoolController;
use App\Http\Controllers\Employer\SchoolPartnershipController;
use App\Http\Controllers\Employer\ScreeningAnalyticsController;
use App\Http\Controllers\Employer\ScreeningSetController;
use App\Http\Controllers\Employer\ShortlistController;
use App\Http\Controllers\Employer\SourcingAnalyticsController;
use App\Http\Controllers\Employer\TalentPoolController;
use App\Http\Controllers\EmployerDiscoveryAnalyticsController;
use App\Http\Controllers\EmployerFaqController;
use App\Http\Controllers\EmployerFeedController;
use App\Http\Controllers\EmployerFollowController;
use App\Http\Controllers\EmployerMatchController;
use App\Http\Controllers\EmployerQuestionController;
use App\Http\Controllers\EmployerShortlistController;
use App\Http\Controllers\EventRegistrationController;
use App\Http\Controllers\FeatureIdeaController;
use App\Http\Controllers\FirstDayController;
use App\Http\Controllers\FoundingEmployerController;
use App\Http\Controllers\GeneralApplicationController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\HireChecklistController;
use App\Http\Controllers\HireOutcomeController;
use App\Http\Controllers\HireTaskController;
use App\Http\Controllers\HiringFeedbackController;
use App\Http\Controllers\HiringReviewCaseController;
use App\Http\Controllers\InterviewAnswerController;
use App\Http\Controllers\InterviewAvailabilityController;
use App\Http\Controllers\InterviewCalendarController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\InterviewFollowUpController;
use App\Http\Controllers\InterviewManagementController;
use App\Http\Controllers\InterviewPracticeController;
use App\Http\Controllers\InterviewPreparationController;
use App\Http\Controllers\InterviewReadinessController;
use App\Http\Controllers\InterviewScorecardController;
use App\Http\Controllers\JobAlertController;
use App\Http\Controllers\JobComparisonController;
use App\Http\Controllers\JobDirectoryController;
use App\Http\Controllers\JobInvitationController;
use App\Http\Controllers\JobOfferController;
use App\Http\Controllers\JobOutboundController;
use App\Http\Controllers\JobPageController;
use App\Http\Controllers\JobReportController;
use App\Http\Controllers\ListingImpressionController;
use App\Http\Controllers\LiveJobOutboundController;
use App\Http\Controllers\MessageReportController;
use App\Http\Controllers\NewHireController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfferComparisonController;
use App\Http\Controllers\PortalAppController;
use App\Http\Controllers\PortalUpdateController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\PrivateMessageController;
use App\Http\Controllers\ProfessionalReferenceController;
use App\Http\Controllers\ProfileCorrectionController;
use App\Http\Controllers\ProfileReportController;
use App\Http\Controllers\PushDeviceController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\ReferenceResponseController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\ReputationAnalyticsController;
use App\Http\Controllers\ResponsivenessController;
use App\Http\Controllers\ResumeBuilderController;
use App\Http\Controllers\ResumeMatchController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SkillEndorsementController;
use App\Http\Controllers\SkillGapController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SubmissionUpdateController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TradeSchoolController;
use App\Http\Controllers\TrainingDirectoryController;
use App\Http\Controllers\WorkforceAnalyticsController;
use App\Http\Middleware\RequireStaffTwoFactor;
use App\Models\EmployerFeed;
use App\Models\HiringEvent;
use App\Models\JobCampaign;
use App\Support\PortalNavigation;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

$domain = config('app.portal_domain');

Route::get('/robots.txt', function () use ($domain) {
    $public = config('app.public_indexing') && (! $domain || request()->getHost() === $domain);
    $rules = $public ? "Allow: /\nDisallow: /jobs/*/out\nSitemap: ".route('sitemap') : 'Disallow: /';

    return response("User-agent: *\n".$rules."\n")->header('Content-Type', 'text/plain');
})->name('robots');

Route::domain($domain)->group(function () use ($domain) {
    Route::post('/listing-impressions', ListingImpressionController::class)->middleware('throttle:60,1,impressions-');
    Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
    Route::get('/sitemaps/jobs-{page}.xml', SitemapController::class)->where('page', '[1-9][0-9]{0,6}')->name('sitemap.jobs');
    Route::get('/career-paths', CareerPathController::class)->name('careers.index');
    Route::get('/apprenticeships', [TrainingDirectoryController::class, 'apprenticeships'])->name('apprenticeships.index');
    Route::get('/trade-schools', [TradeSchoolController::class, 'directory'])->name('schools.index');
    Route::get('/trade-schools/{slug}-{id}', [TradeSchoolController::class, 'show'])->where('slug', '[a-z0-9-]+')->whereNumber('id')->name('schools.show');
    Route::get('/training', TrainingDirectoryController::class)->name('training.index');
    Route::get('/career-paths/{department}', CareerPathController::class)->where('department', '[a-z][a-z0-9-]*')->name('careers.show');
    Route::get('/salaries', SalaryController::class)->name('salaries.index');
    Route::get('/salaries/{role}/{state?}/{city?}', SalaryController::class)
        ->where(['role' => '[a-z][a-z0-9-]*', 'state' => '[a-z][a-z0-9-]*', 'city' => '[a-z0-9][a-z0-9-]*'])->name('salaries.show');
    Route::get('/jobs/locations', [JobDirectoryController::class, 'locations'])->name('jobs.locations');
    Route::get('/jobs/in/{state}/{city?}', JobDirectoryController::class)->name('jobs.place');
    Route::get('/jobs/department/{department}/in/{state}/{city?}', JobDirectoryController::class)
        ->where(['department' => '[a-z0-9-]+', 'state' => '[a-z0-9-]+', 'city' => '[a-z0-9-]+'])->name('jobs.department.place');
    Route::get('/jobs/category/{category}', JobDirectoryController::class)->name('jobs.category');
    Route::get('/jobs/category/{category}/in/{state}/{city?}', JobDirectoryController::class)
        ->where(['category' => '[a-z0-9-]+', 'state' => '[a-z0-9-]+', 'city' => '[a-z0-9-]+'])->name('jobs.category.place');
    Route::get('/jobs/category/{category}/{state}', JobDirectoryController::class)->name('jobs.category.legacy');
    Route::get('candidates', CandidateDirectoryController::class)->middleware('throttle:60,1,candidate-directory-')->name('candidates.index');
    Route::get('candidates/@{handle}', [CandidateProfileController::class, 'show'])->where('handle', '[a-z0-9-]{3,32}')->middleware('throttle:60,1,candidate-view-')->name('candidates.show');
    Route::post('candidates/@{handle}/report/{project?}', [ProfileReportController::class, 'profile'])
        ->where('handle', '[a-z0-9-]{3,32}')->whereNumber('project')
        ->middleware('throttle:6,1,profile-report-')->name('candidates.report');
    Route::post('candidates/@{handle}/contact', [ContactRequestController::class, 'store'])->where('handle', '[a-z0-9-]{3,32}')
        ->middleware(['auth', 'verified', 'can:employer-portal', 'throttle:10,1,contact-send-'])->name('candidates.contact');
    Route::put('candidates/@{handle}/save', [ShortlistController::class, 'save'])->where('handle', '[a-z0-9-]{3,32}')
        ->middleware(['auth', 'verified', 'can:employer-portal', 'throttle:40,1,shortlist-save-'])->name('candidates.save');
    Route::post('portfolio-activity/{id}/{revision}', [PortfolioController::class, 'activity'])
        ->whereNumber(['id', 'revision'])->middleware(['signed:relative', 'throttle:120,1,portfolio-activity-'])
        ->name('candidates.portfolio.activity');
    Route::get('candidates/@{handle}/portfolio/{id}/{photo}', [PortfolioController::class, 'sharedPhoto'])
        ->where('handle', '[a-z0-9-]{3,32}')->whereNumber('id')->whereUuid('photo')
        ->middleware('throttle:240,1,portfolio-image-')->name('candidates.portfolio.photo');
    Route::get('candidates/@{handle}/photo', [CandidateProfileController::class, 'photo'])->where('handle', '[a-z0-9-]{3,32}')->middleware('throttle:120,1,candidate-photo-')->name('candidates.photo');
    Route::get('/j/{code}/{channel}', [JobCampaignController::class, 'open'])
        ->where('code', '[a-z0-9]{16}')->whereIn('channel', array_keys(JobCampaign::CHANNELS))
        ->middleware('throttle:120,1,job-share-')->name('jobs.share');
    Route::get('/e/{id}/{channel}', [EventPromotionController::class, 'open'])->whereNumber('id')
        ->whereIn('channel', array_keys(HiringEvent::CHANNELS))->middleware('throttle:120,1,event-share-')->name('events.share');
    Route::get('/events', [EventRegistrationController::class, 'browse'])->name('events.index');
    Route::get('/hiring-events/{slug}-{id}', [HiringEventController::class, 'landing'])
        ->where('slug', '[a-z0-9-]+')->whereNumber('id')->name('events.show');
    // A standalone, read-only document. Never initialize a portal session inside someone else's site.
    Route::get('/embed/jobs/{widget}', [JobWidgetController::class, 'show'])->whereUuid('widget')
        ->withoutMiddleware('web')->middleware('throttle:180,1,job-widget-')->name('jobs.widget');
    // Keep the comparison separate from /companies/{slug} and single-host account routes.
    Route::get('/compare/companies', [CompanyComparisonController::class, 'show'])->name('companies.compare');
    Route::post('/compare/companies', [CompanyComparisonController::class, 'update'])
        ->middleware('throttle:60,1,compare-companies-')->name('companies.compare.update');

    // On single-host sites, /companies belongs to the employer account.
    Route::get($domain ? '/companies' : '/hiring-companies', CompanyDirectoryController::class)->name('companies.index');
    foreach (array_keys(config('information')) as $slug) {
        Route::view('/'.$slug, 'information', ['slug' => $slug])->name('info.'.$slug);
    }
    Route::get('feature-requests', [FeatureIdeaController::class, 'index'])->name('features.index');
    Route::match(['put', 'delete'], 'feature-requests/{id}/vote', [FeatureIdeaController::class, 'vote'])
        ->whereNumber('id')->middleware(['auth', 'verified', 'throttle:40,1,feature-vote-'])->name('features.vote');
    Route::post('newsletter', NewsletterController::class)->middleware('throttle:5,1,newsletter-')->name('newsletter.store');
    Route::post('feedback', [SupportController::class, 'feedback'])->middleware('throttle:5,1,support-store-')->name('feedback.store');
    Route::get('refer/{code}', [ReferralController::class, 'open'])->where('code', '[a-f0-9]{40}')
        ->middleware(['guest', 'throttle:30,1,referral-open-'])->name('referrals.open');

    Route::get('early-access', [EarlyAccessController::class, 'index'])->middleware('guest')->name('early-access');
    Route::post('early-access', [EarlyAccessController::class, 'store'])->middleware(['guest', 'throttle:5,1,early-access-'])->name('early-access.store');
    Route::view('/trust-and-safety', 'support.safety')->name('safety');
    Route::prefix('reference-response')->name('reference.')->controller(ReferenceResponseController::class)
        ->middleware('throttle:30,1,reference-link-')->group(function () {
            Route::get('open/{token}', 'open')->where('token', '[A-Za-z0-9]{64}')->name('open');
            Route::view('done', 'references.reply', ['reference' => null])->name('done');
            Route::get('{id}', 'show')->whereNumber('id')->name('show');
            Route::post('{id}', 'respond')->whereNumber('id')->middleware('throttle:8,1,reference-reply-')->name('respond');
        });

    Route::prefix('help')->name('guest.support.')->controller(SupportController::class)->group(function () {
        Route::get('contact', 'create')->name('create');
        Route::post('contact', 'store')->middleware('throttle:5,1,support-store-')->name('store');
        Route::get('requests/{ticket}/access', 'access')->middleware('throttle:20,1,support-access-')->name('access');
        Route::post('requests/{ticket}/access', 'confirm')->middleware('throttle:10,1,support-confirm-')->name('confirm');
        Route::post('requests/{ticket}/resend', 'resend')->middleware('throttle:3,1,support-resend-')->name('resend');
        Route::get('requests/{ticket}', 'show')->name('show');
        Route::post('requests/{ticket}/rating', 'rate')->middleware('throttle:10,1,support-rating-')->name('rate');
        Route::post('requests/{ticket}/reply', 'reply')->middleware('throttle:10,1,support-reply-')->name('reply');
        Route::get('requests/{ticket}/files/{message}/{file}', 'file')->whereNumber(['message', 'file'])->middleware('throttle:60,1,support-file-')->name('file');
    });
    Route::prefix('help')->name('help.')->controller(HelpCenterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('topics/{slug}', 'category')->where('slug', '[a-z0-9-]+')->name('category');
        Route::get('articles/{slug}', 'article')->where('slug', '[a-z0-9-]+')->name('article');
        Route::post('articles/{slug}/feedback', 'feedback')->where('slug', '[a-z0-9-]+')
            ->middleware('throttle:20,1,article-feedback-')->name('feedback');
    });
    Route::view('/for-candidates', 'for-candidates')->name('for-candidates');
    Route::view('/employers', 'employers')->name('employers');
    Route::get('/pricing', PricingController::class)->name('pricing');
    Route::post('/pricing/engagement', [PricingController::class, 'engagement'])
        ->middleware('throttle:20,1,pricing-')->name('pricing.engagement');
    Route::get('/', JobDirectoryController::class)->name('home');
    Route::get('/jobs', JobDirectoryController::class)->name('jobs.index');
    Route::get('/jobs/compare', [JobComparisonController::class, 'show'])->name('jobs.compare');
    Route::post('/jobs/compare', [JobComparisonController::class, 'update'])->middleware('throttle:60,1,compare-')->name('jobs.compare.update');
    Route::post('/jobs/compare/location', [JobComparisonController::class, 'location'])->middleware('throttle:30,1,compare-location-')->name('jobs.compare.location');
    Route::get('/jobs/department/{department}', JobDirectoryController::class)
        ->where('department', '[a-z0-9-]+')->name('jobs.department');
    Route::get('/jobs/{slug}-{id}', [JobPageController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')->whereNumber('id')->name('jobs.listing');
    Route::get('/jobs/partner/{slug}-{id}', [JobPageController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')->whereNumber('id')->defaults('kind', 'partner')->name('jobs.partner');
    Route::get('/jobs/{kind}/{id}', [JobPageController::class, 'legacy'])
        ->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->name('jobs.show');
    Route::get('/jobs/{kind}/{id}/report', [JobReportController::class, 'form'])->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->name('jobs.report');
    Route::post('/jobs/{kind}/{id}/report', [JobReportController::class, 'store'])->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->middleware('throttle:5,1,job-report-')->name('jobs.report.store');
    Route::post('/jobs/live/{slug}/out', LiveJobOutboundController::class)->middleware('throttle:30,1,live-out-')->name('jobs.live.out');
    Route::post('/jobs/{kind}/{id}/out', JobOutboundController::class)
        ->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->middleware('signed')->name('jobs.continue');
    Route::get('/jobs/{kind}/{id}/out', JobOutboundController::class)
        ->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->name('jobs.out');

    if ($domain) {
        // Preserve public links from before the account pages moved.
        foreach (['login' => 'login', 'register' => 'register', 'forgot-password' => 'password.request', 'dashboard' => 'dashboard'] as $path => $route) {
            Route::get($path, fn () => to_route($route, request()->query()));
        }
    }
});

Route::domain(config('fortify.domain'))->group(function () use ($domain) {
    // Installation metadata and worker updates must work without session cookies.
    Route::withoutMiddleware('web')->group(function () {
        Route::get('manifest.webmanifest', [PortalAppController::class, 'manifest'])->name('portal.manifest');
        Route::get('portal-worker.js', [PortalAppController::class, 'worker'])->name('portal.worker');
    });

    if ($domain) {
        Route::post('/listing-impressions', ListingImpressionController::class)
            ->middleware(['auth', 'verified', 'can:candidate-portal', 'throttle:60,1,impressions-']);
        Route::get('/', fn () => to_route('dashboard'));
    }

    Route::get('invitations/{token}', [EarlyAccessController::class, 'open'])->middleware(['guest', 'throttle:30,1,invite-open-'])
        ->where('token', '[A-Za-z0-9]{64}')->name('invitations.open');
    Route::post('stripe/webhook', StripeWebhookController::class)
        ->withoutMiddleware(PreventRequestForgery::class)->name('stripe.webhook');

    Route::middleware(['auth', 'verified'])->prefix('disputes')->name('disputes.')->controller(ContentDisputeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('hiring-ratings', [HiringReviewCaseController::class, 'index'])->name('ratings.index');
        Route::post('hiring-ratings/{company}', [HiringReviewCaseController::class, 'store'])
            ->whereNumber('company')->middleware('throttle:5,1,hiring-concern-')->name('ratings.store');
        Route::post('hiring-ratings/{id}/appeal', [HiringReviewCaseController::class, 'appeal'])
            ->whereNumber('id')->middleware('throttle:5,1,hiring-appeal-')->name('ratings.appeal');
        Route::post('appeals/{report}', 'appeal')->whereNumber('report')
            ->middleware(['can:candidate-portal', 'can:profile.own.view', 'can:profile.own.update', 'throttle:8,1,content-appeal-'])->name('appeal');
        Route::post('endorsements/{endorsement}', 'endorsement')->whereNumber('endorsement')
            ->middleware('throttle:8,1,content-endorsement-')->name('endorsement');
        Route::post('{dispute}/reply', 'reply')->whereNumber('dispute')->middleware('throttle:10,1,content-reply-')->name('reply');
    });

    Route::middleware(['auth', 'verified'])->prefix('support')->name('support.')->controller(SupportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('feedback', 'feedback')->middleware('throttle:5,1,support-store-')->name('feedback');
        Route::post('/', 'store')->middleware('throttle:5,1,support-store-')->name('store');
        Route::get('{ticket}', 'show')->name('show');
        Route::post('{ticket}/rating', 'rate')->middleware('throttle:10,1,support-rating-')->name('rate');
        Route::post('{ticket}/reply', 'reply')->middleware('throttle:10,1,support-reply-')->name('reply');
        Route::get('{ticket}/files/{message}/{file}', 'file')->whereNumber(['message', 'file'])->middleware('throttle:60,1,support-file-')->name('file');
    });

    Route::middleware(['auth', 'verified', 'can:use-offers'])->prefix('new-hires')->name('hires.')
        ->where(['offer' => '[0-9]+'])->controller(NewHireController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{offer}', 'show')->name('show');
            Route::get('{offer}/first-day.ics', [FirstDayController::class, 'calendar'])->name('calendar');
            Route::patch('{offer}', 'update')->middleware(['can:applications.own.update', 'throttle:15,1,new-hires-'])->name('update');
            Route::middleware('can:applications.own.update')->group(function () {
                Route::patch('{offer}/outcome', [HireOutcomeController::class, 'update'])
                    ->middleware('throttle:12,1,hire-outcome-')->name('outcome');
                Route::patch('{offer}/check-in', [FirstDayController::class, 'checkIn'])->middleware('throttle:10,1,hire-check-in-')->name('check-in');
                Route::patch('{offer}/first-day', [FirstDayController::class, 'update'])->middleware('throttle:15,1,hire-plan-')->name('first-day');
                Route::post('{offer}/questions', [FirstDayController::class, 'question'])->middleware('throttle:6,1,hire-question-')->name('questions.store');
                Route::post('{offer}/questions/{question}', [FirstDayController::class, 'question'])->whereNumber('question')
                    ->middleware('throttle:20,1,hire-answer-')->name('questions.answer');
                Route::post('{offer}/tasks', [HireTaskController::class, 'update'])->middleware('throttle:30,1,hire-add-')->name('tasks.store');
                Route::patch('{offer}/tasks/{task}', [HireTaskController::class, 'update'])->whereNumber('task')
                    ->middleware('throttle:60,1,hire-task-')->name('tasks.update');

                Route::middleware(['can:employer-portal', 'can:jobs.own.view'])->prefix('templates')->name('templates.')
                    ->where(['company' => '[1-9][0-9]*', 'template' => '[1-9][0-9]*'])->controller(HireChecklistController::class)
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('{company}/create', 'form')->name('create');
                        Route::get('{company}/{template}/edit', 'form')->name('edit');
                        Route::post('{company}', 'save')->middleware('throttle:30,1,hire-template-add-')->name('store');
                        Route::match(['patch', 'delete'], '{company}/{template}', 'save')->middleware('throttle:30,1,hire-template-edit-')->name('update');
                    });
            });
        });

    Route::middleware(['auth', 'verified', 'can:use-offers'])->prefix('offers')->name('offers.')
        ->where(['entry' => '[0-9]+', 'offer' => '[0-9]+', 'source' => 'application|pipeline|revision'])
        ->controller(JobOfferController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::middleware('can:candidate-portal')->controller(OfferComparisonController::class)
                ->prefix('compare')->where(['item' => '[0-9]+'])->group(function () {
                    Route::get('/', 'index')->name('compare');
                    Route::middleware('can:applications.own.update')->name('compare.')->group(function () {
                        Route::post('letter', 'addLetter')->name('letter');
                        Route::get('add', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::get('{item}/edit', 'edit')->name('edit');
                        Route::patch('{item}', 'update')->name('update');
                        Route::delete('{item}', 'destroy')->name('destroy');
                    });
                });
            Route::get('{offer}', 'show')->name('show');
            Route::patch('{offer}', 'respond')->middleware(['can:applications.own.update', 'throttle:20,1,offers-respond-'])->name('respond');
            Route::middleware(['can:employer-portal', 'can:jobs.own.view', 'can:applications.own.update'])->group(function () {
                Route::post('{offer}/hire', 'hire')->middleware('throttle:10,1,offers-hire-')->name('hire');
                Route::get('prepare/{source}/{entry}', 'create')->name('create');
                Route::post('prepare/{source}/{entry}', 'prepare')->middleware('throttle:30,1,offers-prepare-')->name('prepare');
            });
        });

    Route::middleware(['auth', 'verified', 'can:use-interviews'])->prefix('interviews')->name('interviews.')
        ->where(['entry' => '[0-9]+', 'interview' => '[0-9]+'])->controller(InterviewController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('readiness', InterviewReadinessController::class)->middleware('can:candidate-portal')->name('readiness');
            Route::middleware('can:candidate-portal')->prefix('answers')->name('answers.')
                ->controller(InterviewAnswerController::class)->where(['id' => '[1-9][0-9]*'])->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('choices', 'choices')->name('choices');
                    Route::get('{id}/text', 'text')->name('text');
                    Route::middleware('can:applications.own.update')->group(function () {
                        Route::get('create', 'create')->name('create');
                        Route::get('{id}/edit', 'edit')->name('edit');
                        Route::middleware('throttle:40,1,interview-answers-')->group(function () {
                            Route::post('/', 'save')->name('store');
                            Route::put('{id}', 'save')->name('update');
                            Route::delete('{id}', 'destroy')->name('destroy');
                        });
                    });
                });
            Route::middleware('can:candidate-portal')->prefix('practice')->name('practice.')
                ->controller(InterviewPracticeController::class)->where(['id' => '[0-9]+'])->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{id}', 'show')->name('show');
                    Route::middleware(['can:applications.own.update', 'throttle:40,1,interview-practice-'])->group(function () {
                        Route::post('/', 'store')->name('store');
                        Route::put('{id}', 'answer')->name('answer');
                        Route::delete('{id}', 'destroy')->name('destroy');
                    });
                });
            Route::middleware('can:candidate-portal')->controller(InterviewFollowUpController::class)->group(function () {
                Route::get('{interview}/follow-up', 'show')->name('follow-up');
                Route::put('{interview}/follow-up', 'save')
                    ->middleware(['can:applications.own.update', 'throttle:30,1,interview-follow-up-'])->name('follow-up.save');
            });
            Route::get('{interview}/prepare', [InterviewPreparationController::class, 'show'])
                ->middleware('can:candidate-portal')->name('prepare');
            Route::put('{interview}/prepare', [InterviewPreparationController::class, 'save'])
                ->middleware(['can:candidate-portal', 'can:applications.own.update', 'throttle:30,1,interview-prep-'])
                ->name('preparation.save');
            Route::middleware('can:applications.own.update')->group(function () {
                Route::get('availability', [InterviewAvailabilityController::class, 'edit'])->name('availability');
                Route::put('availability', [InterviewAvailabilityController::class, 'update'])->name('availability.update');
                Route::prefix('calendars/{provider}')->where(['provider' => 'google|microsoft'])
                    ->middleware('throttle:15,1,calendar-connect-')->name('calendars.')->controller(InterviewCalendarController::class)->group(function () {
                        Route::post('/', 'connect')->name('connect');
                        Route::get('callback', 'callback')->name('callback');
                        Route::post('check', 'check')->name('check');
                        Route::delete('/', 'disconnect')->name('disconnect');
                    });
            });
            Route::middleware(['can:employer-portal', 'can:jobs.own.view'])->group(function () {
                Route::get('scorecards', [InterviewScorecardController::class, 'index'])->name('scorecards.index');
                Route::get('{interview}/scorecard', [InterviewScorecardController::class, 'show'])->name('scorecards.show');
                Route::put('{interview}/scorecard', [InterviewScorecardController::class, 'save'])
                    ->middleware(['can:applications.own.update', 'throttle:30,1,interview-scorecard-'])->name('scorecards.save');
                Route::get('calendar', [InterviewManagementController::class, 'calendar'])->name('calendar.index');
                Route::get('{interview}/brief', [InterviewManagementController::class, 'brief'])->name('brief');
            });
            Route::patch('{interview}/manage', [InterviewManagementController::class, 'manage'])
                ->middleware(['can:applications.own.update', 'throttle:30,1,interview-manage-'])->name('manage');
            Route::get('{interview}', 'show')->name('show');
            Route::get('{interview}/calendar.ics', 'calendar')->name('calendar');
            Route::patch('{interview}', 'update')->middleware('throttle:20,1,interview-update-')->name('update');
            Route::middleware(['can:employer-portal', 'can:jobs.own.view', 'can:applications.own.update'])->group(function () {
                Route::get('application/{entry}', 'createForApplication')->name('application.create');
                Route::post('application/{entry}', 'storeForApplication')->middleware('throttle:10,1,interview-send-')->name('application.store');
                Route::get('schedule/{entry}', 'create')->name('create');
                Route::post('schedule/{entry}', 'store')->middleware('throttle:10,1,interview-send-')->name('store');
            });
        });

    Route::middleware(['auth', 'verified', 'can:use-messages'])->prefix('messages')->name('messages.')
        ->where(['contact' => '[0-9]+'])->controller(PrivateMessageController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('reports', [MessageReportController::class, 'index'])->name('reports.index');
            $conversation = static function (string $key) {
                Route::post($key.'/report/{message}', [MessageReportController::class, 'store'])
                    ->whereNumber('message')->middleware('throttle:6,1,message-report-')->name('reports.store');
                Route::get($key, 'show')->name('show');
                Route::post($key, 'store')->middleware('throttle:'.config('recruiting.messages_per_minute').',1,message-send-')->name('store');
                Route::post($key.'/read', 'read')->middleware('throttle:60,1,message-read-')->name('read');
                Route::patch($key, 'update')->middleware('throttle:30,1,message-update-')->name('update');
            };
            Route::prefix('questions')->name('questions.')->where(['question' => '[0-9]+', 'listing' => '[0-9]+'])->group(function () use ($conversation) {
                Route::get('ask/{slug}/{listing?}', [EmployerQuestionController::class, 'create'])->name('create');
                Route::post('ask/{slug}/{listing?}', [EmployerQuestionController::class, 'store'])
                    ->middleware('throttle:'.config('recruiting.hourly_limit').',60,ask-employer-')->name('ask');
                Route::get('blocks', [EmployerQuestionController::class, 'blocks'])->name('blocks');
                Route::post('{question}/block', [EmployerQuestionController::class, 'block'])->name('block');
                Route::delete('{question}/block', [EmployerQuestionController::class, 'unblock'])->name('unblock');
                $conversation('{question}');
            });
            $conversation('{contact}');
        });

    Route::middleware(['auth', 'verified'])->prefix('live')->name('live.')
        ->controller(PortalUpdateController::class)->group(function () {
            Route::post('authorize', 'authorize')->middleware('throttle:30,1,portal-auth-')->name('authorize');
            Route::get('{channel}', 'state')->where('channel', 'portal\.[a-f0-9]{64}')
                ->middleware('throttle:120,1,portal-state-')->name('state');
        });

    Route::middleware(['auth', 'verified', 'throttle:30,1,push-devices-'])->prefix('notifications/devices')
        ->name('notifications.devices.')->controller(PushDeviceController::class)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::patch('{id}', 'update')->whereUuid('id')->name('update');
            Route::delete('{id}', 'destroy')->whereUuid('id')->name('destroy');
            Route::post('{id}/test', 'test')->whereUuid('id')->middleware('throttle:3,1,push-tests-')->name('test');
        });

    Route::middleware(['auth', 'verified', 'can:view-announcements'])->controller(AnnouncementController::class)->group(function () {
        Route::get('announcements', 'index')->name('announcements.index');
        Route::get('announcements/panel', 'panel')->name('announcements.panel');
        Route::patch('announcements/read-all', 'readAll')->middleware('throttle:20,1,announcement-all-')->name('announcements.read-all');
        Route::patch('announcements/{id}', 'update')->whereNumber('id')->middleware('throttle:60,1,announcement-read-')->name('announcements.update');
    });

    Route::middleware(['auth', 'verified'])->prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('preferences', 'preferences')->name('preferences');
        Route::put('preferences', 'save')->name('save');
        Route::post('read-all', 'readAll')->name('read-all');
        Route::post('{id}/open', 'open')->whereUuid('id')->name('open');
        Route::patch('{id}', 'status')->whereUuid('id')->name('status');
    });

    Route::middleware(['auth', 'verified', 'can:share-referrals'])->controller(ReferralController::class)->group(function () {
        Route::get('referrals', 'index')->name('referrals.index');
        Route::post('referrals', 'store')->middleware('throttle:20,1,referral-link-')->name('referrals.store');
    });

    Route::get('dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');
    Route::get('shortcuts/{shortcut}', [PortalAppController::class, 'shortcut'])
        ->whereIn('shortcut', array_keys(PortalNavigation::LAUNCH))
        ->middleware(['auth', 'verified'])->name('portal.shortcut');
    Route::patch('dashboard/guide', [DashboardController::class, 'guide'])
        ->middleware(['auth', 'verified', 'throttle:20,1,setup-guide-'])->name('dashboard.guide');
    Route::match(['get', 'post'], 'job-alerts/{alert}/unsubscribe', [JobAlertController::class, 'unsubscribe'])
        ->whereNumber('alert')->middleware(['signed', 'throttle:20,1,unsubscribe-'])->name('alerts.unsubscribe');

    Route::get('event-calendar/{id}/{kind}.ics', [EventRegistrationController::class, 'calendar'])
        ->whereNumber('id')->whereIn('kind', ['event', 'interview'])->middleware(['auth', 'verified'])->name('events.calendar');

    Route::middleware(['auth', 'verified', 'can:candidate-portal'])->name('candidate.')->group(function () use ($domain) {
        Route::delete('my-events/invitations/{invite}', [EventPromotionController::class, 'dismiss'])->whereNumber('invite')->name('events.dismiss');
        Route::prefix('my-events')->name('events.')->controller(EventRegistrationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{id}', 'show')->whereNumber('id')->name('show');
            Route::post('{id}', 'update')->whereNumber('id')->middleware('throttle:30,1,event-rsvp-')->name('update');
        });
        Route::prefix('invitations')->name('invitations.')->middleware('can:profile.own.view')->controller(JobInvitationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::patch('{id}', 'respond')->whereNumber('id')->middleware(['can:profile.own.update', 'throttle:30,1,invite-respond-'])->name('respond');
        });
        Route::prefix('contact-requests')->name('contacts.')->middleware('can:profile.own.view')->controller(ContactRequestController::class)->group(function () {
            Route::get('/', 'received')->name('index');
            Route::patch('{id}', 'respond')->whereNumber('id')->middleware(['can:profile.own.update', 'throttle:30,1,contact-review-'])->name('respond');
        });
        Route::prefix('references')->name('references.')->middleware('can:profile.own.view')->controller(ProfessionalReferenceController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware(['can:profile.own.update', 'throttle:8,1,reference-send-'])->name('store');
            Route::patch('{id}', 'manage')->whereNumber('id')->middleware(['can:profile.own.update', 'throttle:20,1,reference-manage-'])->name('manage');
        });
        Route::prefix('endorsements')->name('endorsements.')->middleware('can:profile.own.view')->controller(SkillEndorsementController::class)->group(function () {
            Route::get('/', 'candidate')->name('index');
            Route::post('/', 'store')->middleware(['can:profile.own.update', 'throttle:10,1,endorsement-request-'])->name('store');
            Route::patch('{id}', 'manage')->whereNumber('id')->middleware(['can:profile.own.update', 'throttle:30,1,endorsement-manage-'])->name('manage');
        });
        Route::prefix('portfolio')->name('portfolio.')->controller(PortfolioController::class)
            ->middleware('can:profile.own.view')->where(['id' => '[1-9][0-9]*'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('analytics', 'analytics')->name('analytics');
                Route::get('{id}/photos/{photo}', 'photo')->whereUuid('photo')->middleware('throttle:240,1,portfolio-photo-')->name('photo');
                Route::middleware('can:profile.own.update')->group(function () {
                    Route::get('create', 'edit')->name('create');
                    Route::get('{id}/edit', 'edit')->name('edit');
                    Route::middleware('throttle:30,1,portfolio-write-')->group(function () {
                        Route::post('/', 'save')->name('store');
                        Route::put('{id}', 'save')->name('update');
                        Route::patch('{id}/visibility', 'visibility')->name('visibility');
                        Route::delete('{id}', 'destroy')->name('destroy');
                    });
                });
            });
        Route::post('content-corrections/{report}', ProfileCorrectionController::class)->whereNumber('report')
            ->middleware(['can:profile.own.view', 'can:profile.own.update', 'throttle:10,1,profile-corrections-'])->name('corrections.submit');
        Route::prefix('privacy-center')->name('privacy.')->middleware('can:profile.own.view')->group(function () {
            Route::get('/', [CandidatePrivacyController::class, 'index'])->name('index');
            Route::patch('visibility', [CandidateProfileController::class, 'visibility'])->middleware('can:profile.own.update')->name('visibility');
            Route::delete('sharing', [CandidatePrivacyController::class, 'revoke'])->middleware('throttle:20,1,privacy-revoke-')->name('revoke');
        });
        Route::prefix('professional-profile')->middleware('can:profile.own.view')->name('profile.')->controller(CandidateProfileController::class)->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::get('preview', 'preview')->name('preview');
            Route::get('photo', 'photo')->name('photo');
            Route::put('/', 'save')->middleware(['can:profile.own.update', 'throttle:20,1,profile-save-'])->name('save');
            Route::patch('visibility', 'visibility')->middleware('can:profile.own.update')->name('visibility');
        });
        if ($domain) {
            // Same-origin requests from the candidate portal share the board's session.
            Route::post('compare/companies', [CompanyComparisonController::class, 'update'])
                ->middleware(['can:jobs.view', 'throttle:60,1,compare-companies-'])->name('employers.compare');
            Route::post('jobs/compare', [JobComparisonController::class, 'update'])->middleware(['can:jobs.view', 'throttle:60,1,compare-'])->name('compare.update');
        }
        Route::prefix('my-employers')->name('employers.')->middleware('can:jobs.view')->group(function () {
            Route::get('/', [EmployerMatchController::class, 'index'])->name('index');
            Route::put('preferences', [EmployerMatchController::class, 'preferences'])->middleware('throttle:30,1,employer-preferences-')->name('preferences');
            Route::controller(EmployerShortlistController::class)->middleware('can:jobs.saved.view')
                ->where(['company' => '[1-9][0-9]*', 'list' => '[1-9][0-9]*'])->group(function () {
                    Route::get('saved', 'index')->name('saved');
                    Route::middleware(['can:jobs.saved.create', 'throttle:60,1,save-employer-'])->group(function () {
                        Route::put('saved/{company}', 'save')->name('save');
                        Route::patch('saved/{company}', 'update')->name('update');
                        Route::post('lists', 'listName')->name('lists.create');
                        Route::patch('lists/{list}', 'listName')->name('lists.rename');
                    });
                    Route::delete('saved/{company}', 'remove')->middleware('can:jobs.saved.delete')->name('remove');
                    Route::delete('lists/{list}', 'deleteList')->middleware('can:jobs.saved.delete')->name('lists.delete');
                });
        });
        Route::get('saved-jobs', [CandidateController::class, 'saved'])->middleware('can:jobs.saved.view')->name('saved');
        Route::match(['put', 'delete'], 'saved-jobs/{kind}/{id}', [CandidateController::class, 'bookmark'])
            ->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->name('bookmark');
        Route::get('skills-gap', SkillGapController::class)->middleware('can:jobs.view')->name('skills-gap');
        Route::prefix('career-development')->controller(CareerDevelopmentController::class)->name('development.')
            ->middleware('can:profile.own.view')->where(['id' => '[1-9][0-9]*', 'step' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::middleware(['can:profile.own.update', 'throttle:60,1,development-'])->group(function () {
                    Route::post('goals', 'saveGoal')->name('goals.store');
                    Route::put('goals/{id}', 'saveGoal')->name('goals.update');
                    Route::patch('goals/{id}/toggle/{step?}', 'toggle')->name('goals.toggle');
                    Route::delete('goals/{id}', 'deleteGoal')->name('goals.destroy');
                    Route::post('training', 'saveTraining')->name('training.store');
                    Route::put('training/{id}', 'saveTraining')->name('training.update');
                    Route::delete('training/{id}', 'deleteTraining')->name('training.destroy');
                });
            });
        Route::prefix('recommendations')->controller(RecommendationController::class)->middleware('can:jobs.view')->name('recommendations.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('preferences', 'preferences')->name('preferences');
            Route::put('preferences', 'update')->name('update');
            Route::post('search', 'search')->name('search');
            Route::delete('history', 'clearHistory')->name('clear-history');
            Route::delete('hidden', 'restore')->name('restore');
            Route::match(['put', 'delete'], 'hidden/{kind}/{id}', 'dismiss')
                ->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->name('dismiss');
        });
        Route::prefix('certifications')->controller(CandidateCertificationController::class)->name('certifications.')
            ->middleware('can:profile.own.view')->where(['id' => '[1-9][0-9]*'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{id}/history', 'history')->middleware('throttle:60,1,certification-history-')->name('history');
                Route::get('{id}/file', 'file')->middleware('throttle:60,1,certification-file-')->name('file');
                Route::middleware(['can:profile.own.update', 'throttle:20,1,certification-edit-'])->group(function () {
                    Route::post('/', 'save')->name('store');
                    Route::post('{id}/renew', 'renew')->name('renew');
                    Route::post('{id}/reviews/{review}/appeal', 'requestReview')->whereNumber('review')->name('appeal');
                    Route::post('{id}/reviews', 'requestReview')->name('reviews.store');
                    Route::patch('{id}/reviews/{review}/badge', 'badge')->whereNumber('review')->name('badge');
                    Route::delete('{id}/reviews/{review}', 'withdrawReview')->whereNumber('review')->name('reviews.destroy');
                    Route::put('{id}', 'save')->name('update');
                    Route::delete('{id}', 'destroy')->name('destroy');
                });
            });
        Route::prefix('cover-letters')->controller(CoverLetterController::class)->name('letters.')
            ->middleware('can:profile.own.view')->where(['id' => '[1-9][0-9]*'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('library', 'library')->middleware('throttle:60,1,letters-library-')->name('library');
                Route::get('{id}/content', 'content')->middleware('throttle:60,1,letters-read-')->name('content');
                Route::middleware('can:profile.own.update')->group(function () {
                    Route::get('create', 'edit')->name('create');
                    Route::get('{id}/edit', 'edit')->name('edit');
                    Route::put('{id?}', 'save')->middleware('throttle:40,1,letters-save-')->name('save');
                    Route::delete('{id}', 'destroy')->middleware('throttle:10,1,letters-delete-')->name('destroy');
                });
            });
        Route::match(['get', 'post'], 'resumes/match', ResumeMatchController::class)
            ->middleware(['can:profile.own.view', 'can:jobs.view', 'throttle:60,1,resume-match-'])->name('resumes.match');
        Route::prefix('resumes/builder')->controller(ResumeBuilderController::class)->name('resumes.')
            ->middleware(['can:profile.own.view', 'can:profile.own.update'])->group(function () {
                Route::get('/', 'edit')->name('builder');
                Route::get('sources', 'sources')->middleware('throttle:30,1,resume-sources-')->name('sources');
                Route::put('/', 'save')->middleware('throttle:40,1,resume-draft-')->name('save');
                Route::post('duplicate', 'duplicate')->middleware('throttle:20,1,resume-copy-')->name('duplicate');
                Route::delete('/', 'destroy')->middleware('throttle:10,1,resume-delete-')->name('discard');
            });
        Route::prefix('resumes')->controller(CandidateResumeController::class)->name('resumes.')
            ->middleware('can:profile.own.view')->where(['id' => '[1-9][0-9]*'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{id}/file', 'file')->middleware('throttle:60,1,resume-file-')->name('file');
                Route::middleware(['can:profile.own.update', 'throttle:20,1,resume-edit-'])->group(function () {
                    Route::post('/', 'save')->name('store');
                    Route::post('builder/library', 'publish')->name('publish');
                    Route::put('{id}', 'save')->name('update');
                    Route::patch('{id}/default', 'makeDefault')->name('default');
                    Route::delete('{id}', 'destroy')->name('destroy');
                });
            });
        Route::prefix('applications/hiring-feedback')->name('hiring-feedback.')
            ->middleware(['can:applications.own.view', 'can:applications.own.update'])
            ->controller(HiringFeedbackController::class)->where(['listing' => '[1-9][0-9]*'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{listing}', 'show')->name('show');
                Route::post('{listing}', 'store')->middleware('throttle:10,1,hiring-feedback-')->name('store');
            });
        Route::get('applications/readiness', [CandidateController::class, 'readiness'])
            ->middleware(['can:applications.own.view', 'can:profile.own.view'])->name('applications.readiness');
        Route::get('applications/insights', [CandidateController::class, 'insights'])
            ->middleware('can:applications.own.view')->name('insights.index');
        Route::get('applications/actions', [CandidateController::class, 'actions'])
            ->middleware('can:applications.own.view')->name('actions.index');
        Route::prefix('my-interests')->name('interests.')->controller(CandidateInterestController::class)
            ->middleware('can:applications.own.view')->where(['id' => '[0-9]+', 'listing' => '[0-9]+'])->group(function () {
                Route::get('/', 'history')->name('index');
                Route::get('express/{slug}/{listing?}', 'create')->middleware('can:applications.own.create')->name('create');
                Route::post('express/{slug}/{listing?}', 'store')->middleware(['can:applications.own.create', 'throttle:10,1,interest-apply-'])->name('store');
                Route::get('{id}', 'receipt')->name('show');
                Route::patch('{id}', 'withdraw')->middleware(['can:applications.own.withdraw', 'throttle:20,1,interest-withdraw-'])->name('withdraw');
            });
        Route::prefix('general-applications')->name('general.')->controller(GeneralApplicationController::class)
            ->middleware('can:applications.own.view')->where(['id' => '[0-9]+'])->group(function () {
                Route::get('/', 'history')->name('index');
                Route::get('apply/{slug}', 'create')->middleware('can:applications.own.create')->name('create');
                Route::post('apply/{slug}', 'store')->middleware(['can:applications.own.create', 'throttle:10,1,general-apply-'])->name('store');
                Route::get('{id}', 'receipt')->name('show');
                Route::patch('{id}', 'withdraw')->middleware(['can:applications.own.withdraw', 'throttle:20,1,general-withdraw-'])->name('withdraw');
            });
        Route::prefix('submitted-applications')->controller(SubmissionController::class)
            ->middleware('can:applications.own.view')->name('submissions.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('apply/{listing}', 'create')->whereNumber('listing')->name('create');
                Route::post('apply/{listing}', 'store')->whereNumber('listing')
                    ->middleware(['can:applications.own.create', 'throttle:10,1,apply-'])->name('store');
                Route::get('{id}', 'show')->whereNumber('id')->name('show');
                Route::get('{id}/resume', 'candidateResume')->whereNumber('id')
                    ->middleware('throttle:60,1,submitted-resume-')->name('resume');
                Route::post('{id}/questions/{message}', [ApplicationCommunicationController::class, 'answer'])->whereNumber(['id', 'message'])
                    ->middleware(['can:applications.own.update', 'throttle:20,1,application-answer-'])->name('answer');
                Route::patch('{id}/interview', [SubmissionUpdateController::class, 'reply'])->whereNumber('id')
                    ->middleware(['can:applications.own.update', 'throttle:20,1,application-reply-'])->name('reply');
                Route::delete('{id}/portfolio/{project}', 'unlinkProject')->whereNumber(['id', 'project'])
                    ->middleware(['can:applications.own.withdraw', 'throttle:30,1,application-portfolio-'])->name('portfolio.remove');
                Route::patch('{id}/withdraw', 'withdraw')->whereNumber('id')
                    ->middleware(['can:applications.own.withdraw', 'throttle:20,1,withdraw-'])->name('withdraw');
            });
        Route::prefix('applications')->controller(ApplicationController::class)->middleware('can:applications.own.view')->name('applications.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('board', 'board')->name('board');
            Route::get('board/add', 'editor')->middleware('can:applications.own.create')->name('add');
            Route::post('board/add', 'saveCard')->middleware(['can:applications.own.create', 'throttle:30,1,track-'])->name('create-card');
            Route::middleware('can:applications.own.update')->where(['source' => 'submission|tracker', 'id' => '[0-9]+'])->group(function () {
                Route::get('board/{source}/{id}', 'editor')->name('editor');
                Route::patch('board/{source}/{id}', 'saveCard')->name('save-card');
            });
            Route::get('track/{kind}/{id}', 'track')->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->name('track');
            Route::post('track/{kind}/{id}', 'store')->whereIn('kind', ['direct', 'partner'])->whereNumber('id')
                ->middleware(['can:applications.own.create', 'throttle:30,1,track-'])->name('store');
            Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
            Route::patch('{id}', 'update')->whereNumber('id')->middleware('can:applications.own.update')->name('update');
            Route::delete('{id}', 'destroy')->whereNumber('id')->middleware('can:applications.own.withdraw')->name('destroy');
        });
        Route::prefix('following')->controller(EmployerFollowController::class)->middleware('can:job-alerts.own.view')->name('following.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{company}', 'profile')->whereNumber('company')->name('profile');
            Route::put('{company}', 'store')->whereNumber('company')->middleware(['can:job-alerts.own.create', 'throttle:30,1,follow-'])->name('store');
            Route::patch('{company}', 'update')->whereNumber('company')->middleware('can:job-alerts.own.update')->name('update');
            Route::delete('{company}', 'destroy')->whereNumber('company')->middleware('can:job-alerts.own.delete')->name('destroy');
        });
        Route::prefix('job-alerts')->controller(JobAlertController::class)->middleware('can:job-alerts.own.view')->name('alerts.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'form')->middleware('can:job-alerts.own.create')->name('create');
            Route::post('preview', 'preview')->middleware(['can:job-alerts.own.create', 'throttle:60,1,alert-preview'])->name('preview');
            Route::post('{id}/test', 'testEmail')->whereNumber('id')->middleware(['can:job-alerts.own.create', 'throttle:3,10,alert-test'])->name('test');
            Route::post('/', 'save')->middleware(['can:job-alerts.own.create', 'throttle:15,1,alert-create-'])->name('store');
            Route::get('{id}/edit', 'form')->whereNumber('id')->middleware('can:job-alerts.own.update')->name('edit');
            Route::put('{id}', 'save')->whereNumber('id')->middleware('can:job-alerts.own.update')->name('update');
            Route::patch('{id}/status', 'status')->whereNumber('id')->middleware('can:job-alerts.own.update')->name('status');
            Route::delete('{id}', 'delete')->whereNumber('id')->middleware('can:job-alerts.own.delete')->name('delete');
        });
    });

    Route::middleware(['auth', 'verified', 'can:employer-portal'])->name('employer.')->group(function () {
        Route::middleware(['can:jobs.own.view', 'can:applications.own.view', 'can:applications.own.update'])->group(function () {
            Route::prefix('job-invitations')->name('invitations.')->controller(JobInvitationController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('templates', 'templates')->name('templates');
                Route::post('templates', 'save')->middleware('throttle:20,1,invite-template-')->name('templates.store');
                Route::put('templates/{id}', 'save')->whereNumber('id')->middleware('throttle:20,1,invite-template-')->name('templates.update');
                Route::delete('templates/{id}', 'remove')->whereNumber('id')->name('templates.delete');
                Route::get('new/{profile}', 'compose')->whereNumber('profile')->name('compose');
                Route::post('new/{profile}', 'store')->whereNumber('profile')->middleware('throttle:10,1,invite-send-')->name('store');
            });
            Route::prefix('applicants')->name('applicants.')->controller(ApplicationCommunicationController::class)->group(function () {
                Route::get('compose', 'compose')->name('compose');
                Route::post('preview', 'compose')->middleware('throttle:30,1,application-preview-')->name('preview');
                Route::post('send', 'send')->middleware('throttle:10,1,application-send-')->name('send');
                Route::get('templates', 'templates')->name('templates');
                Route::post('templates', 'save')->middleware('throttle:20,1,response-create-')->name('templates.store');
                Route::put('templates/{template}', 'save')->whereNumber('template')->name('templates.update');
                Route::delete('templates/{template}', 'delete')->whereNumber('template')->name('templates.delete');
            });
            Route::get('action-center', [ActionCenterController::class, 'index'])->name('actions.index');
            Route::patch('action-center/deadlines', [ActionCenterController::class, 'deadlines'])
                ->middleware('throttle:20,1,recruiting-deadlines-')->name('actions.deadlines');
        });
        Route::middleware(['can:jobs.own.view', 'can:applications.own.view'])->controller(RecruitingRecordController::class)
            ->where(['id' => '[0-9]+'])->group(function () {
                Route::get('applicants/{id}/record', 'application')->name('applicants.record');
                Route::get('pipeline/{id}/record', 'pipeline')->name('pipeline.record');
                Route::get('shortlists/{id}/record', 'shortlist')->name('shortlists.record');
            });
        Route::prefix('finalists')->name('finalists.')->controller(FinalistController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'can:applications.own.update'])
            ->where(['id' => '[0-9]+', 'review' => '[0-9]+', 'source' => 'application|pipeline'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{id}', 'show')->name('show');
                Route::middleware('throttle:60,1,finalist-edit-')->group(function () {
                    Route::post('from/{source}/{id}', 'store')->name('store');
                    Route::post('{id}/reviews', 'assign')->name('assign');
                    Route::delete('{id}/reviews/{review}', 'cancel')->name('cancel');
                    Route::patch('{id}/reviews/{review}', 'submit')->name('submit');
                    Route::post('{id}/decisions', 'decide')->name('decide');
                });
            });
        Route::middleware(['can:jobs.own.view', 'can:applications.own.view'])->controller(ApplicantComparisonController::class)->group(function () {
            Route::get('applicants/compare', 'show')->name('applicants.compare');
            Route::post('applicants/compare', 'update')->middleware('throttle:90,1,applicant-comparison-')->name('applicants.compare.update');
        });
        Route::get('applicants', [ApplicantController::class, 'index'])
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('applicants.index');
        Route::post('applicants/{id}/pipeline', [ApplicantController::class, 'pipeline'])->whereNumber('id')
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'can:applications.own.update', 'throttle:60,1,applicant-pipeline-'])
            ->name('applicants.pipeline');
        Route::middleware(['can:jobs.own.view', 'can:applications.own.view', 'throttle:6,1,profile-report-'])
            ->controller(ProfileReportController::class)->group(function () {
                Route::post('recruiting/profiles/{handle}/report/{project?}', 'profile')
                    ->where('handle', '[a-z0-9-]{3,32}')->whereNumber('project')->name('profiles.report');
                Route::post('applicants/{id}/portfolio/{project}/report', 'application')
                    ->whereNumber(['id', 'project'])->name('applicants.portfolio.report');
            });
        Route::post('recruiting/portfolio-activity/{id}/{revision}', [PortfolioController::class, 'activity'])
            ->whereNumber(['id', 'revision'])
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'signed:relative', 'throttle:120,1,portfolio-activity-'])
            ->name('portfolio.activity');
        Route::get('applicants/{id}/portfolio/{project}/{photo}', [PortfolioController::class, 'applicationPhoto'])
            ->whereNumber(['id', 'project'])->whereUuid('photo')
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'throttle:120,1,application-photo-'])
            ->name('applicants.portfolio.photo');
        Route::get('applicants/{id}/resume', [SubmissionController::class, 'employerResume'])->whereNumber('id')
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'throttle:60,1,applicant-resume-'])
            ->name('applicants.resume');
        Route::patch('applicants/{id}/review', [SubmissionController::class, 'review'])->whereNumber('id')
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'can:applications.own.update', 'throttle:60,1,review-applicant-'])
            ->name('applicants.review');
        Route::post('applicants/{id}/update', [SubmissionUpdateController::class, 'send'])->whereNumber('id')
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'can:applications.own.update', 'throttle:30,1,applicant-update-'])
            ->name('applicants.update');
        Route::get('shared-references', [ProfessionalReferenceController::class, 'shared'])->name('references.index');
        Route::get('endorsement-requests', [SkillEndorsementController::class, 'employer'])->name('endorsements.index');
        Route::patch('endorsement-requests/{id}', [SkillEndorsementController::class, 'respond'])->whereNumber('id')
            ->middleware('throttle:30,1,endorsement-review-')->name('endorsements.respond');
        Route::get('sent-requests', [ContactRequestController::class, 'sent'])->name('contacts.index');
        Route::post('sent-requests/{handle}', [ContactRequestController::class, 'store'])->where('handle', '[a-z0-9-]{3,32}')
            ->middleware('throttle:10,1,contact-send-')->name('contacts.store');
        Route::prefix('hiring-teams')->name('teams.')->controller(HiringTeamController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->where(['company' => '[0-9]+', 'member' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('companies/{company}', 'invite')->middleware(['can:company.own.update', 'throttle:10,1,hiring-invite-'])->name('invite');
                Route::post('companies/{company}/profile', [RecruiterProfileController::class, 'store'])
                    ->middleware('throttle:10,1,recruiter-profile-')->name('profiles.store');
                Route::patch('profiles/{profile}', [RecruiterProfileController::class, 'approve'])
                    ->whereNumber('profile')->middleware('can:company.own.update')->name('profiles.approve');
                Route::delete('profiles/{profile}', [RecruiterProfileController::class, 'remove'])
                    ->whereNumber('profile')->name('profiles.remove');
                Route::post('{member}/accept', 'accept')->name('accept');
                Route::patch('{member}', 'role')->middleware('can:company.own.update')->name('role');
                Route::delete('{member}', 'remove')->name('remove');
            });
        Route::prefix('pipeline')->name('pipeline.')->controller(PipelineController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->where(['entry' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{entry}', 'show')->name('show');
                Route::middleware(['can:applications.own.update', 'throttle:60,1,pipeline-edit-'])->group(function () {
                    Route::post('/', 'store')->name('store');
                    Route::post('{entry}/collaboration', [CollaborationController::class, 'share'])->name('collaboration');
                    Route::patch('{entry}/tasks/{task}', [CollaborationController::class, 'update'])->whereNumber('task')->name('tasks.update');
                    Route::patch('{entry}/advancement', 'advancement')->name('advancement');
                    Route::patch('{entry}/assign', 'assign')->name('assign');
                    Route::patch('{entry}/follow-up', 'followUp')->name('follow-up');
                    Route::patch('{entry}', 'update')->name('update');
                    Route::delete('{entry}', 'remove')->name('remove');
                });
            });
        Route::prefix('candidate-interest')->name('interests.')->controller(CandidateInterestController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->where(['id' => '[0-9]+', 'listing' => '[0-9]+'])->group(function () {
                Route::get('/', 'inbox')->name('index');
                Route::get('{id}', 'show')->name('show');
                Route::patch('{id}', 'review')->middleware(['can:applications.own.update', 'throttle:40,1,interest-review-'])->name('review');
            });
        Route::prefix('general-applicants')->name('general.')->controller(GeneralApplicationController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->where(['id' => '[0-9]+'])->group(function () {
                Route::get('/', 'inbox')->name('index');
                Route::get('{id}', 'show')->name('show');
                Route::get('{id}/resume', 'resume')->middleware('throttle:60,1,general-resume-')->name('resume');
                Route::patch('{id}', 'review')->middleware(['can:applications.own.update', 'throttle:40,1,general-review-'])->name('review');
            });
        Route::prefix('talent-pools')->name('pools.')->controller(TalentPoolController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])
            ->where(['company' => '[0-9]+', 'pool' => '[0-9]+', 'entry' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::middleware(['can:applications.own.update', 'throttle:60,1,talent-pool-'])->group(function () {
                    Route::post('{company}', 'create')->name('create');
                    Route::patch('{company}/pools/{pool}', 'rename')->name('rename');
                    Route::delete('{company}/pools/{pool}', 'destroy')->name('destroy');
                    Route::post('entries', 'add')->name('add');
                    Route::patch('{company}/entries/{entry}', 'update')->name('update');
                    Route::delete('{company}/entries/{entry}', 'remove')->name('remove');
                });
            });
        Route::prefix('candidate-search')->name('search.')->controller(CandidateSearchController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('recommendations', 'recommendations')->middleware('can:jobs.own.view')->name('recommendations');
            Route::post('/', 'store')->middleware('throttle:20,1,candidate-search-')->name('store');
            Route::patch('{search}/alerts', 'frequency')->whereNumber('search')->middleware('throttle:20,1,candidate-alerts-')->name('frequency');
            Route::get('{search}/matches/{batch}', 'matches')->whereNumber('search')->whereUuid('batch')->name('matches');
            Route::delete('{search}', 'destroy')->whereNumber('search')->name('destroy');
            Route::put('{handle}/save', [ShortlistController::class, 'save'])->where('handle', '[a-z0-9-]{3,32}')
                ->middleware('throttle:40,1,shortlist-save-')->name('save');
        });
        Route::prefix('shortlists')->name('shortlists.')->controller(ShortlistController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('bulk', 'bulk')->middleware('throttle:15,1,shortlist-bulk-')->name('bulk');
            Route::post('lists', 'createList')->middleware('throttle:30,1,shortlist-create-')->name('create');
            Route::patch('lists/{list}', 'renameList')->whereNumber('list')->name('rename');
            Route::delete('lists/{list}', 'deleteList')->whereNumber('list')->name('delete');
            Route::patch('candidates/{saved}', 'update')->whereNumber('saved')->name('update');
            Route::delete('candidates/{saved}', 'remove')->whereNumber('saved')->name('remove');
        });

        Route::get('analytics', AnalyticsController::class)->middleware('can:jobs.own.view')->name('analytics');
        Route::get('analytics/responsiveness', ResponsivenessController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.responsiveness');
        Route::prefix('analytics/reputation')->middleware(['can:company.own.view', 'can:company.own.update'])
            ->controller(ReputationAnalyticsController::class)->group(function () {
                Route::get('/', 'employer')->name('analytics.reputation');
                Route::post('{company}/improvements', 'store')->whereNumber('company')
                    ->middleware('throttle:10,1,reputation-plan-')->name('analytics.reputation.store');
                Route::patch('{company}/improvements/{improvement}', 'finish')->whereNumber(['company', 'improvement'])
                    ->middleware('throttle:10,1,reputation-finish-')->name('analytics.reputation.finish');
            });
        Route::get('analytics/discovery', [EmployerDiscoveryAnalyticsController::class, 'employer'])
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.discovery');
        Route::get('analytics/workforce', [WorkforceAnalyticsController::class, 'employer'])
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.workforce');
        Route::get('analytics/screening', ScreeningAnalyticsController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.screening');
        Route::get('analytics/engagement', EngagementAnalyticsController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.engagement');
        Route::get('analytics/events', EventAnalyticsController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view', 'can:company.own.view', 'can:company.own.update'])->name('analytics.events');
        Route::get('analytics/distribution', DistributionAnalyticsController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.distribution');
        Route::get('analytics/sourcing', SourcingAnalyticsController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.sourcing');
        Route::get('analytics/recruiting', RecruitingAnalyticsController::class)
            ->middleware(['can:jobs.own.view', 'can:applications.own.view'])->name('analytics.recruiting');
        Route::get('locations/{zip}', [CompanyController::class, 'location'])->where('zip', '[0-9]{5}')->name('location');
        Route::middleware(['can:subscription.own.view', 'can:company.own.view'])->group(function () {
            Route::get('plan', PlanController::class)->name('plan');
            Route::post('jobs/{listing}/upgrades/{type}/credit', [OrderController::class, 'redeem'])
                ->middleware(['can:subscription.own.update', 'throttle:15,1,promotion-credit-'])->name('orders.redeem');
            Route::prefix('plan/{company}')->whereNumber('company')->name('billing.')
                ->controller(BillingController::class)->middleware(['can:subscription.own.update', 'throttle:15,1,plan-'])->group(function () {
                    Route::post('checkout', 'checkout')->name('checkout');
                    Route::get('{reference}/return', 'returned')->whereUuid('reference')->name('return');
                    Route::post('{reference}/{action}', 'manage')->whereUuid('reference')
                        ->whereIn('action', ['continue', 'discard', 'refresh', 'portal', 'cancel', 'resume', 'preview', 'change', 'undo'])->name('manage');
                });
        });
        Route::post('companies/{company}/founding', [FoundingEmployerController::class, 'apply'])->whereNumber('company')
            ->middleware(['can:company.own.view', 'can:company.own.update', 'throttle:10,1,founding-apply-'])->name('companies.founding');
        Route::prefix('school-partnerships')->name('schools.')->middleware(['can:company.own.view', 'can:company.own.update'])
            ->where(['id' => '[0-9]+', 'company' => '[0-9]+', 'program' => '[0-9]+', 'partnership' => '[0-9]+'])->group(function () {
                Route::get('/', [SchoolController::class, 'index'])->name('index');
                Route::post('company/{company}', [SchoolController::class, 'submit'])->middleware('throttle:8,1,school-submit-')->name('submit');
                Route::post('{id}/programs', [SchoolController::class, 'program'])->name('programs.store');
                Route::match(['put', 'delete'], '{id}/programs/{program}', [SchoolController::class, 'program'])->name('programs.manage');
                Route::match(['post', 'delete'], '{id}/board/{kind}', [SchoolController::class, 'feature'])->whereIn('kind', ['jobs', 'events'])->name('feature');
                Route::post('{id}/requests', [SchoolPartnershipController::class, 'apply'])->middleware('throttle:10,1,school-request-')->name('apply');
                Route::patch('{id}/requests/{partnership}', [SchoolPartnershipController::class, 'decide'])->name('decide');
            });
        Route::get('companies', [CompanyController::class, 'index'])->middleware('can:company.own.view')->name('companies.index');
        Route::get('companies/{company}/career-photos/{photo}', [CareerPageController::class, 'previewPhoto'])
            ->whereUuid('photo')->middleware('can:company.own.view')->name('companies.photo');
        Route::get('companies/{company}/preview', [CompanyProfileController::class, 'preview'])
            ->middleware('can:company.own.view')->name('companies.preview');
        Route::middleware('can:company.own.update')->name('companies.')->group(function () {
            Route::prefix('companies/{company}/faqs')->middleware('can:company.own.view')->name('faqs.')
                ->controller(EmployerFaqController::class)->where(['company' => '[0-9]+', 'faq' => '[0-9]+'])->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('create', 'form')->name('create');
                    Route::get('{faq}/edit', 'form')->name('edit');
                    Route::post('/', 'save')->middleware('throttle:20,1,faq-write-')->name('store');
                    Route::put('{faq}', 'save')->middleware('throttle:20,1,faq-write-')->name('update');
                    Route::delete('{faq}', 'destroy')->name('destroy');
                });
            Route::prefix('companies/{company}/hiring-ratings')->middleware('can:company.own.view')
                ->controller(HiringResponseController::class)->where(['company' => '[0-9]+'])->group(function () {
                    Route::get('/', 'show')->name('ratings');
                    Route::post('/', 'update')->middleware('throttle:10,1,hiring-response-')->name('ratings.update');
                });
            Route::prefix('companies/{company}/verification')->middleware('can:company.own.view')
                ->controller(BusinessVerificationController::class)->where(['company' => '[0-9]+', 'verification' => '[0-9]+'])->group(function () {
                    Route::get('/', 'show')->name('verification');
                    Route::post('email', 'send')->middleware('throttle:3,15,business-email-')->name('verification.email');
                    Route::post('{verification}/confirm', 'confirm')->middleware('throttle:6,15,business-confirm-')->name('verification.confirm');
                    Route::post('{verification}/dns', 'dns')->middleware('throttle:6,1,business-dns-')->name('verification.dns');
                    Route::post('/', 'submit')->middleware('throttle:8,60,business-submit-')->name('verification.submit');
                    Route::delete('{verification}', 'withdraw')->name('verification.withdraw');
                });
            Route::prefix('companies/{company}/widget')->middleware('can:company.own.view')->controller(JobWidgetController::class)->group(function () {
                Route::get('/', 'edit')->name('widget');
                Route::put('/', 'update')->middleware('throttle:20,1,widget-settings-')->name('widget.update');
                Route::get('preview', 'preview')->name('widget.preview');
            });
            Route::get('companies/{company}/careers', [CareerPageController::class, 'edit'])->middleware('can:company.own.view')->name('careers');
            Route::put('companies/{company}/careers', [CareerPageController::class, 'update'])
                ->middleware(['can:company.own.view', 'throttle:20,1,career-page-'])->name('careers.update');
            Route::get('companies/create', [CompanyController::class, 'form'])->name('create');
            Route::post('companies', [CompanyController::class, 'save'])->name('store');
            Route::get('companies/{company}/edit', [CompanyController::class, 'form'])->name('edit');
            Route::put('companies/{company}', [CompanyController::class, 'save'])->whereNumber('company')->name('update');
        });

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order:reference}', [OrderController::class, 'show'])->middleware('throttle:30,1,order-view-')->name('orders.show');
        Route::post('orders/{order:reference}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:10,1,order-cancel-')->name('orders.cancel');
        Route::post('jobs/{listing}/upgrades/{type}', [OrderController::class, 'checkout'])->middleware('throttle:10,1,order-checkout-')->name('orders.checkout');

        Route::prefix('job-templates/questions')->name('templates.questions.')->middleware('can:jobs.own.create')
            ->controller(ScreeningSetController::class)->where(['set' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('create', 'form')->name('create');
                Route::post('/', 'save')->middleware('throttle:30,1,questions-create-')->name('store');
                Route::get('{set}/edit', 'form')->middleware('can:jobs.own.update')->name('edit');
                Route::put('{set}', 'save')->middleware('can:jobs.own.update')->name('update');
                Route::delete('{set}', 'destroy')->middleware('can:jobs.own.delete')->name('destroy');
            });

        Route::prefix('job-templates')->name('templates.')->middleware('can:jobs.own.create')->controller(JobTemplateController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'save')->middleware('throttle:30,1,template-create-')->name('store');
            Route::get('{template}/edit', 'edit')->whereNumber('template')->middleware('can:jobs.own.update')->name('edit');
            Route::put('{template}', 'save')->whereNumber('template')->middleware('can:jobs.own.update')->name('update');
            Route::delete('{template}', 'destroy')->whereNumber('template')->middleware('can:jobs.own.delete')->name('destroy');
        });

        Route::prefix('job-feeds')->name('feeds.')->controller(EmployerFeedController::class)
            ->middleware(array_map(fn ($ability) => 'can:'.$ability, EmployerFeed::PERMISSIONS))->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{feed}', 'show')->whereNumber('feed')->name('show');
                Route::post('/', 'save')->middleware('throttle:8,1,employer-feed-save-')->name('save');
                Route::post('{feed}', 'manage')->whereNumber('feed')->middleware('throttle:4,1,employer-feed-change-')->name('manage');
            });

        Route::prefix('jobs/import')->name('imports.')->middleware(['can:jobs.own.view', 'can:jobs.own.create'])
            ->controller(ListingImportController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('sample.csv', 'sample')->name('sample');
                Route::post('preview', 'preview')->middleware('throttle:10,1,listing-preview-')->name('preview');
                Route::get('{token}/errors.csv', 'report')->whereUuid('token')->name('report');
                Route::post('{token}/confirm', 'store')->whereUuid('token')->middleware('throttle:10,1,listing-import-')->name('store');
                Route::get('{import}', 'show')->whereNumber('import')->name('show');
            });

        Route::prefix('hiring-events')->name('events.')->controller(HiringEventController::class)
            ->middleware(['can:company.own.view', 'can:company.own.update', 'can:jobs.own.view'])
            ->where(['id' => '[0-9]+', 'company' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('new/{company}', 'create')->name('create');
                Route::post('company/{company}', 'save')->middleware('throttle:20,1,event-create-')->name('store');
                Route::get('{id}', 'show')->name('show');
                Route::get('{id}/preview', 'preview')->name('preview');
                Route::get('{id}/edit', 'edit')->name('edit');
                Route::put('company/{company}/{id}', 'save')->middleware('throttle:30,1,event-edit-')->name('update');
                Route::prefix('{id}/desk')->controller(EventDeskController::class)->where(['visit' => '[0-9]+'])->group(function () {
                    Route::get('/', 'index')->name('desk');
                    Route::get('{visit}', 'show')->name('visit');
                    Route::middleware('throttle:90,1,event-desk-')->group(function () {
                        Route::post('/', 'attendance')->name('attendance');
                        Route::post('walk-in', 'walkIn')->name('walk-in');
                        Route::patch('{visit}', 'update')->name('visit.update');
                        Route::post('{visit}/pipeline', 'pipeline')->middleware(['can:applications.own.view', 'can:applications.own.update'])->name('visit.pipeline');
                    });
                });
                Route::get('{id}/promote', [EventPromotionController::class, 'show'])->name('promote');
                Route::post('{id}/invite', [EventPromotionController::class, 'invite'])->middleware('throttle:10,1,event-invite-')->name('invite');
                Route::post('{id}/slots', [EventRegistrationController::class, 'slots'])->middleware('throttle:30,1,event-slots-')->name('slots');
                Route::patch('{id}', 'change')->middleware('throttle:30,1,event-status-')->name('change');
            });

        Route::prefix('job-marketing')->name('campaigns.')->controller(JobCampaignController::class)
            ->middleware('can:jobs.own.view')->where(['id' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{id}', 'show')->name('show');
                Route::post('/', 'store')->middleware(['can:jobs.own.update', 'throttle:20,1,job-campaign-'])->name('store');
                Route::patch('{id}', 'status')->middleware(['can:jobs.own.update', 'throttle:30,1,job-campaign-status-'])->name('status');
            });

        Route::get('job-listings', [DashboardController::class, 'listings'])->middleware('can:jobs.own.view')->name('listings.index');
        Route::prefix('jobs')->name('listings.')->group(function () {
            Route::get('health', [ListingHealthController::class, 'index'])->middleware('can:jobs.own.view')->name('health');
            Route::post('health', [ListingHealthController::class, 'update'])->middleware(['can:jobs.own.view', 'throttle:15,1,listing-health-'])->name('maintain');
            Route::get('create', [ListingController::class, 'create'])->middleware('can:jobs.own.create')->name('create');
            Route::post('create', [ListingController::class, 'save'])->name('store');
            Route::get('{listing}', [ListingController::class, 'show'])->name('show');
            Route::get('{listing}/edit', [ListingController::class, 'edit'])->name('edit');
            Route::put('{listing}', [ListingController::class, 'save'])->name('update');
            Route::post('{listing}/submit', [ListingController::class, 'submit'])->name('submit');
            Route::post('{listing}/renew', [ListingController::class, 'renew'])->middleware('throttle:10,1,job-renew-')->name('renew');
            Route::post('{listing}/locations', [ListingController::class, 'addLocations'])->middleware('throttle:10,1,listing-locations-')->name('locations');
            Route::post('{listing}/duplicate', [ListingController::class, 'duplicate'])->middleware('throttle:10,1,job-duplicate-')->name('duplicate');
            Route::post('{listing}/unpublish', [ListingController::class, 'unpublish'])->name('unpublish');
            Route::delete('{listing}', [ListingController::class, 'destroy'])->name('destroy');
        });
    });
    require __DIR__.'/settings.php';
});

// Keep the account /companies/create route first on single-host installations.
Route::domain($domain)->post('/companies/{slug}/faqs/{faq}/feedback', [EmployerFaqController::class, 'feedback'])
    ->where('slug', '[a-z0-9-]+')->whereNumber('faq')->middleware('throttle:30,1,faq-feedback-')->name('companies.faqs.feedback');
Route::domain($domain)->get('/companies/{slug}/photos/{photo}', [CompanyProfileController::class, 'photo'])
    ->where('slug', '[a-z0-9-]+')->whereUuid('photo')->name('companies.photo');
Route::domain($domain)->get('/companies/{slug}', [CompanyProfileController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')->name('companies.show');

Route::domain($domain ? 'admin.'.$domain : null)->prefix($domain ? '' : 'admin')->name('admin.')
    ->middleware(['auth', 'verified', 'can:admin.access', RequireStaffTwoFactor::class])->controller(ModerationController::class)->group(function () {
        Route::middleware('can:subscriptions.manage')->prefix('plans')->name('plans.')->group(function () {
            Route::get('/', [SubscriptionPlanController::class, 'index'])->name('index');
            Route::get('create', [SubscriptionPlanController::class, 'form'])->name('create');
            Route::post('/', [SubscriptionPlanController::class, 'save'])->name('store');
            Route::get('{plan}/edit', [SubscriptionPlanController::class, 'form'])->whereNumber('plan')->name('edit');
            Route::put('{plan}', [SubscriptionPlanController::class, 'save'])->whereNumber('plan')->name('update');
            Route::middleware('can:employers.view')->group(function () {
                Route::get('companies', [CompanySubscriptionController::class, 'index'])->name('companies');
                Route::get('companies/{company}', [CompanySubscriptionController::class, 'show'])->whereNumber('company')->name('company');
                Route::put('companies/{company}', [CompanySubscriptionController::class, 'update'])->whereNumber('company')->name('assign');
            });
        });
        Route::get('school-verification', [TradeSchoolController::class, 'queue'])->middleware('can:employers.view')->name('schools.index');
        Route::patch('school-verification/{id}', [TradeSchoolController::class, 'review'])->whereNumber('id')
            ->middleware(['can:employers.view', 'can:employers.update'])->name('schools.review');
        Route::prefix('founding-employers')->name('founding.')->middleware(['can:subscriptions.manage', 'can:employers.view'])
            ->controller(FoundingEmployerController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::patch('{company}/{action}', 'decide')->whereNumber('company')->whereIn('action', ['approve', 'decline', 'enroll', 'revoke'])
                    ->middleware('throttle:60,1,founding-decision-')->name('decide');
            });
        Route::get('referrals', [ReferralController::class, 'report'])->middleware('can:reports.view')->name('referrals.index');
        Route::prefix('prospects')->name('prospects.')->middleware('can:prospects.manage')
            ->controller(ProspectController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('{prospect}', 'show')->whereNumber('prospect')->name('show');
                Route::patch('{prospect}', 'update')->name('update');
                Route::post('{prospect}/activity', 'activity')->name('activity');
                Route::patch('{prospect}/follow-up', 'followUp')->name('follow-up');
                Route::post('{prospect}/invite', 'invite')
                    ->middleware(['can:users.view', 'can:users.update', 'throttle:30,1,invite-create-'])->name('invite');
            });
        Route::prefix('early-access')->name('early-access.')->middleware(['can:users.view', 'can:users.update'])->controller(InvitationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:30,1,invite-create-')->name('store');
            Route::patch('{invitation}/{action}', 'update')->whereNumber('invitation')->whereIn('action', ['approve', 'decline', 'resend', 'revoke'])
                ->middleware('throttle:60,1,invite-action-')->name('update');
        });
        Route::middleware('can:help.manage')->prefix('interview-questions')->name('interview-questions.')
            ->controller(InterviewQuestionController::class)->where(['id' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('create', 'form')->name('create');
                Route::post('/', 'save')->name('store');
                Route::get('{id}/edit', 'form')->name('edit');
                Route::put('{id}', 'save')->name('update');
                Route::delete('{id}', 'destroy')->name('destroy');
            });
        Route::middleware('can:settings.manage')->prefix('announcements')->name('announcements.')->controller(AdminAnnouncementController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'save')->name('store');
            Route::get('{announcement}/edit', 'edit')->whereNumber('announcement')->name('edit');
            Route::put('{id}', 'save')->whereNumber('id')->name('update');
            Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
        });
        Route::middleware('can:settings.manage')->controller(PlatformSettingsController::class)->group(function () {
            Route::get('platform-settings', 'edit')->name('platform.edit');
            Route::put('platform-settings', 'update')->name('platform.update');
            Route::get('platform-settings/social-sign-in', 'social')->name('platform.social');
            Route::put('platform-settings/social-sign-in/{provider}', 'updateSocial')->name('platform.social.update');
        });
        Route::post('feedback', [SupportController::class, 'feedback'])->middleware('throttle:5,1,support-store-')->name('feedback');
        Route::middleware('can:support.manage')->prefix('support')->name('support.')->controller(SupportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('features', [FeatureIdeaController::class, 'index'])->name('features');
            Route::patch('features/{id}', [FeatureIdeaController::class, 'update'])->whereNumber('id')->middleware('throttle:30,1,feature-update-')->name('features.update');
            Route::patch('{ticket}/feature', [FeatureIdeaController::class, 'connect'])->middleware('throttle:30,1,feature-link-')->name('features.connect');
            Route::get('automation', [SupportAutomationController::class, 'index'])->middleware('can:settings.manage')->name('automation');
            Route::put('automation', [SupportAutomationController::class, 'update'])->middleware('can:settings.manage')->name('automation.update');
            Route::get('reports', SupportReportController::class)->middleware('can:reports.view')->name('report');
            Route::get('replies', [SupportReplyController::class, 'index'])->name('replies');
            Route::post('replies', [SupportReplyController::class, 'save'])->name('replies.store');
            Route::put('replies/{reply}', [SupportReplyController::class, 'save'])->name('replies.update');
            Route::patch('replies/{reply}', [SupportReplyController::class, 'availability'])->name('replies.availability');
            Route::get('records/{type}', [SupportAdminController::class, 'search'])->middleware('throttle:60,1,support-search-')->name('records');
            Route::patch('bulk', [SupportAdminController::class, 'bulk'])->middleware('throttle:15,1,support-bulk-')->name('bulk');
            Route::patch('{ticket}/records/{type}', [SupportAdminController::class, 'link'])->name('link');
            Route::get('{ticket}', 'show')->name('show');
            Route::post('{ticket}/reply', 'reply')->middleware('throttle:30,1,support-reply-')->name('reply');
            Route::patch('{ticket}', 'manage')->middleware('throttle:30,1,support-manage-')->name('manage');
            Route::get('{ticket}/files/{message}/{file}', 'file')->whereNumber(['message', 'file'])->middleware('throttle:60,1,support-file-')->name('file');
        });

        Route::middleware('can:help.manage')->prefix('help')->name('help.')->controller(HelpController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('articles/create', 'article')->name('create');
            Route::get('articles/{article}', 'article')->whereNumber('article')->name('edit');
            Route::post('articles', 'saveArticle')->name('store');
            Route::put('articles/{article}', 'saveArticle')->whereNumber('article')->name('update');
            Route::get('categories/create', 'category')->name('categories.create');
            Route::get('categories/{category}', 'category')->whereNumber('category')->name('categories.edit');
            Route::post('categories', 'saveCategory')->name('categories.store');
            Route::put('categories/{category}', 'saveCategory')->whereNumber('category')->name('categories.update');
        });

        Route::middleware('can:audit.view')->prefix('audit-log')->name('audit.')->group(function () {
            Route::get('/', [AuditController::class, 'index'])->name('index');
            Route::get('{event}', [AuditController::class, 'show'])->whereNumber('event')->name('show');
        });

        Route::middleware('can:roles.manage')->prefix('roles')->name('roles.')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::get('{role}', [RoleController::class, 'show'])->whereNumber('role')->name('show');
            Route::middleware('can:permissions.manage')->group(function () {
                Route::get('create', [RoleController::class, 'create'])->name('create');
                Route::post('/', [RoleController::class, 'store'])->name('store');
                Route::put('{role}', [RoleController::class, 'update'])->whereNumber('role')->name('update');
                Route::delete('{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('destroy');
            });
        });

        Route::middleware('can:users.view')->prefix('users')->name('users.')->group(function () {
            Route::get('/', [AdminUserController::class, 'index'])->name('index');
            Route::middleware('can:users.security')->controller(AccountSecurityController::class)->group(function () {
                Route::get('sign-ins', 'history')->name('history');
                Route::get('{user}/security', 'show')->whereNumber('user')->name('security');
                Route::post('{user}/security/{action}', 'change')->whereNumber('user')
                    ->whereIn('action', ['session-revoked', 'sessions-revoked', 'two-factor-required', 'two-factor-optional'])
                    ->middleware('throttle:20,1,staff-security-')->name('security.change');
            });
            Route::get('{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('show');
            Route::get('{user}/roles', [RoleController::class, 'assignments'])->whereNumber('user')
                ->middleware('can:roles.manage')->name('roles');
            Route::put('{user}/roles', [RoleController::class, 'assign'])->whereNumber('user')
                ->middleware('can:roles.manage')->name('roles.update');
            Route::post('{user}/support/{action}', [AdminUserController::class, 'support'])
                ->whereNumber('user')->whereIn('action', ['verification', 'password-reset'])
                ->middleware(['can:users.update', 'throttle:10,1,account-link-'])->name('support');
            Route::post('{user}/moderation/{action}', [AdminUserController::class, 'moderate'])
                ->whereNumber('user')->whereIn('action', ['suspend', 'ban', 'reinstate', 'note'])
                ->middleware(['can:users.moderate', 'throttle:20,1,moderate-'])->name('moderate');
        });

        Route::get('analytics', AdminAnalyticsController::class)->middleware('can:reports.view')->name('analytics');
        Route::get('analytics/responsiveness', ResponsivenessController::class)
            ->middleware('can:reports.view')->name('analytics.responsiveness');
        Route::get('analytics/social-sign-in', [AdminAnalyticsController::class, 'social'])
            ->middleware('can:reports.view')->name('analytics.social');
        Route::get('analytics/reputation', [ReputationAnalyticsController::class, 'platform'])
            ->middleware('can:reports.view')->name('analytics.reputation');
        Route::get('analytics/discovery', [EmployerDiscoveryAnalyticsController::class, 'platform'])
            ->middleware('can:reports.view')->name('analytics.discovery');
        Route::get('analytics/workforce', [WorkforceAnalyticsController::class, 'platform'])
            ->middleware('can:reports.view')->name('analytics.workforce');
        Route::get('analytics/employer-trust', [AdminAnalyticsController::class, 'employerTrust'])
            ->middleware('can:reports.view')->name('analytics.employer-trust');
        Route::get('analytics/trust-safety', [AdminAnalyticsController::class, 'trustSafety'])
            ->middleware('can:reports.view')->name('analytics.trust-safety');
        Route::get('analytics/portfolios', [AdminAnalyticsController::class, 'portfolios'])
            ->middleware('can:reports.view')->name('analytics.portfolios');
        Route::get('analytics/verification', [AdminAnalyticsController::class, 'verification'])
            ->middleware('can:reports.view')->name('analytics.verification');
        Route::get('analytics/growth', [AdminAnalyticsController::class, 'growth'])
            ->middleware('can:reports.view')->name('analytics.growth');
        Route::get('analytics/launch', [AdminAnalyticsController::class, 'launchAnalytics'])
            ->middleware('can:reports.view')->name('analytics.launch');
        Route::prefix('analytics/campaigns')->name('analytics.campaigns')->middleware('can:reports.view')
            ->controller(CampaignController::class)->group(function () {
                Route::get('/', 'index');
                Route::middleware('can:settings.manage')->group(function () {
                    Route::post('/', 'store')->name('.store');
                    Route::patch('{campaign}', 'update')->name('.update');
                    Route::post('{campaign}/links', 'link')->name('.link');
                    Route::put('{campaign}/spend', 'spend')->middleware('can:subscriptions.manage')->name('.spend');
                });
            });
        Route::get('analytics/weekly', [AdminAnalyticsController::class, 'weekly'])
            ->middleware('can:reports.view')->name('analytics.weekly');
        Route::get('analytics/search', [AdminAnalyticsController::class, 'search'])
            ->middleware('can:reports.view')->name('analytics.search');
        Route::get('launch', [AdminAnalyticsController::class, 'launch'])
            ->middleware(['can:reports.view', 'can:settings.manage'])->name('launch');
        Route::get('analytics/health', [AdminAnalyticsController::class, 'health'])
            ->middleware(['can:reports.view', 'can:settings.manage'])->name('analytics.health');
        Route::get('analytics/conversions', [AdminAnalyticsController::class, 'conversions'])
            ->middleware(['can:reports.view', 'can:subscriptions.manage'])->name('analytics.conversions');
        Route::get('analytics/subscriptions', [AdminAnalyticsController::class, 'subscriptions'])
            ->middleware(['can:reports.view', 'can:subscriptions.manage'])->name('analytics.subscriptions');
        Route::get('analytics/revenue', [AdminAnalyticsController::class, 'revenue'])
            ->middleware(['can:reports.view', 'can:subscriptions.manage'])->name('analytics.revenue');

        Route::middleware(['can:settings.manage', 'can:jobs.moderate'])->group(function () {
            Route::get('employer-feeds', [EmployerFeedController::class, 'index'])->name('employer-feeds.index');
            Route::get('employer-feeds/{feed}', [EmployerFeedController::class, 'show'])->whereNumber('feed')->name('employer-feeds.show');
            Route::post('employer-feeds/{feed}', [EmployerFeedController::class, 'review'])->whereNumber('feed')
                ->middleware('throttle:15,1,employer-feed-review-')->name('employer-feeds.review');
            Route::get('feeds', [FeedController::class, 'index'])->name('feeds.index');
            Route::get('feeds/{slug}', [ProviderController::class, 'show'])->name('feeds.show');
            Route::put('feeds/{slug}', [ProviderController::class, 'settings'])->name('feeds.settings');
            Route::put('feeds/{slug}/jobs/{job}', [ProviderController::class, 'visibility'])->whereNumber('job')->name('feeds.visibility');
            Route::put('feeds/{slug}/revenue', [ProviderController::class, 'revenue'])->middleware('can:subscriptions.manage')->name('feeds.revenue');
            Route::post('feeds/{slug}', [FeedController::class, 'update'])->middleware('throttle:10,1,feed-change-')->name('feeds.update');
        });

        Route::middleware(['can:employers.verify', 'throttle:60,1,business-review-'])
            ->prefix('business-verifications')->name('verifications.')->controller(EmployerVerificationController::class)
            ->where(['verification' => '[1-9][0-9]*'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{verification}/inspect', 'inspect')->name('inspect');
                Route::get('{verification}/document', 'document')->name('document');
                Route::patch('{verification}', 'decide')->name('decide');
            });
        Route::middleware(['can:certifications.review', 'throttle:60,1,certification-review-'])
            ->prefix('certification-reviews')->name('certification-reviews.')->controller(CertificationReviewController::class)
            ->where(['review' => '[1-9][0-9]*'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{review}/inspect', 'inspect')->name('inspect');
                Route::get('{review}/document', 'document')->name('document');
                Route::post('{review}/history', 'history')->name('history');
                Route::patch('{review}', 'decide')->name('decide');
            });
        Route::middleware(['can:employers.view', 'can:employers.update', 'can:users.view', 'can:users.moderate'])
            ->prefix('disputes/hiring-ratings')->name('disputes.ratings.')->controller(HiringReviewCaseController::class)->group(function () {
                Route::get('/', 'queue')->name('index');
                Route::patch('{id}', 'resolve')->whereNumber('id')->middleware('throttle:30,1,hiring-decision-')->name('resolve');
            });
        Route::middleware(['can:users.view', 'can:users.moderate'])->prefix('disputes')->name('disputes.')
            ->controller(ContentDisputeController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::patch('{dispute}', 'review')->whereNumber('dispute')->middleware('throttle:30,1,dispute-review-')->name('review');
            });
        Route::middleware(['can:users.view', 'can:users.moderate'])->prefix('profile-reports')->name('profile-reports.')
            ->controller(ProfileModerationController::class)->where(['report' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{report}/inspect', 'inspect')->middleware('throttle:60,1,profile-inspect-')->name('inspect');
                Route::get('{report}/photos/{field}', 'photo')->middleware(['signed', 'throttle:120,1,profile-review-image-'])->name('photo');
                Route::patch('{report}', 'review')->whereNumber('report')->middleware('throttle:30,1,profile-review-')->name('review');
            });
        Route::middleware('can:messages.moderate')->prefix('message-reports')->name('message-reports.')
            ->controller(MessageReviewController::class)->where(['report' => '[0-9]+'])->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{report}/inspect', 'inspect')->middleware('throttle:60,1,message-inspect-')->name('inspect');
                Route::patch('{report}', 'resolve')->middleware('throttle:30,1,message-resolve-')->name('resolve');
            });
        Route::middleware(['can:reports.view', 'can:jobs.moderate'])->group(function () {
            Route::get('reports', [JobReportController::class, 'index'])->name('reports.index');
            Route::patch('reports/{report}', [JobReportController::class, 'resolve'])->name('reports.resolve');
        });

        Route::get('orders', AdminOrderController::class)->middleware('can:subscriptions.manage')->name('orders.index');
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('login', fn () => to_route('admin.dashboard'));

        Route::middleware('can:employers.view')->group(function () {
            Route::get('companies', 'companies')->name('companies.index');
            Route::get('companies/reputations', [EmployerReputationController::class, 'index'])
                ->middleware('can:employers.update')->name('companies.reputations.index');
            Route::post('companies/reputations/{id}', [EmployerReputationController::class, 'decide'])
                ->whereNumber('id')->middleware(['can:employers.update', 'throttle:30,1,reputation-'])->name('companies.reputations.decide');
            Route::get('companies/{company}', 'company')->name('companies.show');
            Route::get('companies/{company}/career-photos/{photo}', [CareerPageController::class, 'reviewPhoto'])
                ->whereUuid('photo')->name('companies.photo');
            Route::post('companies/{company}/review', 'reviewCompany')->middleware('can:employers.update')->name('companies.review');

            Route::middleware(['can:jobs.view', 'can:jobs.moderate'])->group(function () {
                Route::get('jobs', 'listings')->name('listings.index');
                Route::get('jobs/{listing}', 'listing')->name('listings.show');
                Route::post('jobs/{listing}/review', 'reviewListing')->name('listings.review');
            });
        });
    });
