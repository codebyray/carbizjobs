<?php

namespace App\Http\Controllers\Employer;

use App\Actions\StartPromotion;
use App\Enums\ListingStatus;
use App\Enums\PromotionType;
use App\Http\Requests\ListingRequest;
use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Models\State;
use App\Services\BoardNotices;
use App\Services\ListingInsights;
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
        $active = $listing->promotions()->active()->with('order')->get();
        $pending = $listing->orders()->pending()->where('user_id', auth()->id())->first();
        if (Gate::allows('promote', $listing) && ! $pending) {
            foreach (PromotionType::cases() as $type) {
                $offers[] = [$type, StartPromotion::unavailable($listing, $type, $active)];
            }
        }
        $listing->loadCount(['clicks', 'saves', 'views']);
        $clickRate = ListingView::clickRate($listing);

        $quality = EmployerQuality::listing($listing);
        $insight = ListingInsights::forJobs([$listing])[$listing->id] ?? null;
        $suggested = $insight && $active->isEmpty() && $quality->score >= 90 ? $insight->upgrade($offers) : null;

        return view('employer.listings.show', compact('quality', 'insight', 'suggested', 'listing', 'offers', 'active', 'pending', 'clickRate'));
    }

    public function submit(JobListing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing) {
            $job = JobListing::lockForUpdate()->findOrFail($listing->id);
            Gate::authorize('submit', $job);
            $job->ensureReadyForReview();

            $job->forceFill(['status' => ListingStatus::Pending, 'submitted_at' => now()])->save();
            BoardNotices::submitted($job);
        });

        return to_route('dashboard')->with('notice', 'Submitted for review. Your free 30 days start when the job is published.');
    }

    public function renew(JobListing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing) {
            $job = JobListing::lockForUpdate()->findOrFail($listing->id);
            Gate::authorize('renew', $job);
            $job->ensureReadyForReview();
            $job->forceFill([
                'status' => ListingStatus::Pending, 'submitted_at' => now(),
                'published_at' => null, 'expires_at' => null, 'reviewed_at' => null, 'reviewed_by' => null, 'review_notes' => null,
            ])->save();
            BoardNotices::submitted($job);
        });

        return to_route('employer.listings.show', $listing)->with('notice', 'Renewal submitted. Your next 30 days are free and start after approval.');
    }

    public function duplicate(JobListing $listing): RedirectResponse
    {
        Gate::authorize('duplicate', $listing);
        $copy = $listing->employer->jobListings()->create($listing->only($listing->getFillable()));

        return to_route('employer.listings.edit', $copy)->with('notice', 'Draft copied. Check the job details and application link before submitting.');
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
