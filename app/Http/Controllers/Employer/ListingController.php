<?php

namespace App\Http\Controllers\Employer;

use App\Actions\StartPromotion;
use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Http\Requests\ListingRequest;
use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Services\BoardNotices;
use App\Services\CompanyEntitlements;
use App\Services\ListingInsights;
use App\Services\ReferralProgram;
use App\Support\EmployerOnboarding;
use App\Support\EmployerQuality;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ListingController
{
    public function create(Request $request): View|RedirectResponse
    {
        abort_unless(PlatformSetting::option('posting'), 403);
        if (! $request->user()->employers()->accepting()->exists()) {
            return to_route('employer.companies.create', ['posting' => 1]);
        }

        return $this->form($request, new JobListing);
    }

    public function edit(Request $request, JobListing $listing): View
    {
        Gate::authorize('update', $listing);

        return $this->form($request, $listing);
    }

    private function form(Request $request, JobListing $listing): View
    {
        return view('employer.listings.form', [
            'listing' => $listing,
            'guided' => EmployerOnboarding::available($request->user()),
            'companies' => $request->user()->employers()->accepting()->orderBy('name')->get(),
            'departments' => Department::where('is_active', true)->orderBy('sort_order')
                ->with(['categories' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])->get(),
            'types' => EmploymentType::where('is_active', true)->orderBy('sort_order')->get(),
            'states' => State::orderBy('name')->get(),
        ]);
    }

    public function save(ListingRequest $request, ?JobListing $listing = null): RedirectResponse
    {
        $job = DB::transaction(function () use ($request, $listing) {
            $company = $request->user()->employers()->accepting()->lockForUpdate()
                ->findOrFail($request->validated('employer_id'));

            if ($listing) {
                $job = $company->jobListings()->lockForUpdate()->findOrFail($listing->id);
                Gate::authorize('update', $job);
            } else {
                $job = $company->jobListings()->make();
            }

            $job->fill($request->listingData())->forceFill([
                'status' => ListingStatus::Draft,
                'published_at' => null, 'expires_at' => null, 'submitted_at' => null,
                'reviewed_by' => null, 'reviewed_at' => null, 'review_notes' => null,
            ])->save();

            return $job;
        });

        return to_route('employer.listings.show', $job)->with('notice', 'Draft saved. Review your listing before submitting it.');
    }

    public function show(JobListing $listing): View
    {
        Gate::authorize('view', $listing);

        $offers = [];
        $access = null;
        $credits = [];
        $active = $listing->promotions()->active()->with('order')->get();
        $pending = $listing->orders()->pending()->where('user_id', auth()->id())->first();
        if (PlatformSetting::option('paid_upgrades') && Gate::allows('promote', $listing) && ! $pending) {
            if (auth()->user()->can(['company.own.view', 'subscription.own.view', 'subscription.own.update'])) {
                $access = new CompanyEntitlements($listing->employer);
                $credits = $access->promotionCredits();
            }
            foreach (PromotionType::cases() as $type) {
                $offers[] = [$type, StartPromotion::unavailable($listing, $type, $active), StartPromotion::placementIssue($listing, $type, $active)];
            }
        }
        $submissions = auth()->user()->can('applications.own.view') && $listing->employer->status === EmployerStatus::Active
            ? $listing->submissions()->receivedBy(auth()->user())->withVisibleInterview(auth()->user())
                ->latest('id')->paginate(5, pageName: 'applicants')->fragment('applicants')
            : null;
        $listing->loadCount(['clicks', 'saves', 'views']);
        $clickRate = ListingView::clickRate($listing);

        $quality = EmployerQuality::listing($listing);
        $insight = ListingInsights::forJobs([$listing])[$listing->id] ?? null;
        $suggested = $insight && $active->isEmpty() && $quality->score >= 90 ? $insight->upgrade($offers) : null;

        $guided = Gate::allows('submit', $listing) && EmployerOnboarding::available(auth()->user());

        return view('employer.listings.show', compact('guided', 'submissions', 'quality', 'insight', 'suggested', 'listing', 'offers', 'access', 'credits', 'active', 'pending', 'clickRate'));
    }

    public function submit(JobListing $listing): RedirectResponse
    {
        $published = $this->submitListing($listing, 'submit');

        return to_route('dashboard')->with('notice', $published ? 'Job published.' : 'Submitted for review. Your free '.JobListing::termDays().' days start when the job is published.');
    }

    public function renew(JobListing $listing): RedirectResponse
    {
        $published = $this->submitListing($listing, 'renew');

        return to_route('employer.listings.show', $listing)->with('notice', $published ? 'Job renewed.' : 'Renewal submitted. Your next '.JobListing::termDays().' days are free and start after approval.');
    }

    private function submitListing(JobListing $listing, string $action): bool
    {
        return DB::transaction(function () use ($listing, $action) {
            $job = JobListing::lockForUpdate()->findOrFail($listing->id);
            Gate::authorize($action, $job);
            $job->ensureReadyForReview();
            // Close the previous term and any placements before publishing a renewal.
            $job->forceFill([
                'status' => ListingStatus::Pending, 'submitted_at' => now(),
                'published_at' => null, 'expires_at' => null, 'reviewed_at' => null, 'reviewed_by' => null, 'review_notes' => null,
            ])->save();
            $review = PlatformSetting::option($action === 'renew' ? 'review_renewals' : 'review_jobs');
            if ($review || $job->employer->status !== EmployerStatus::Active) {
                BoardNotices::submitted($job);

                return false;
            }

            $job->status = ListingStatus::Published;
            $job->saveOrFail();
            ReferralProgram::published($job->employer, $job);
            BoardNotices::reviewed($job->employer, $job, 'publish');

            return true;
        }, 3);
    }

    public function duplicate(JobListing $listing): RedirectResponse
    {
        Gate::authorize('duplicate', $listing);
        $copy = $listing->employer->jobListings()->create($listing->only($listing->getFillable()));

        return to_route('employer.listings.edit', $copy)->with('notice', 'Draft copied. Check the job details and application method before submitting.');
    }

    public function unpublish(JobListing $listing): RedirectResponse
    {
        $message = DB::transaction(function () use ($listing) {
            $job = JobListing::lockForUpdate()->findOrFail($listing->id);
            Gate::authorize('unpublish', $job);
            $withdraw = $job->status === ListingStatus::Pending;
            $job->forceFill([
                'status' => $withdraw ? ListingStatus::Draft : ListingStatus::Archived,
                'submitted_at' => $withdraw ? null : $job->submitted_at,
            ])->save();

            return $withdraw ? 'Withdrawn from review and returned to drafts.' : 'Listing closed and removed from the public board.';
        });

        return to_route('employer.listings.show', $listing)->with('notice', $message);
    }

    public function destroy(JobListing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing) {
            $job = JobListing::lockForUpdate()->findOrFail($listing->id);
            Gate::authorize('delete', $job);
            $job->delete();
        });

        return to_route('dashboard')->with('notice', 'Listing deleted.');
    }
}
