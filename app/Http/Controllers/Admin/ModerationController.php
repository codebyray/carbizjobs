<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ReviewSubmission;
use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ModerationController
{
    public function dashboard(Request $request): View
    {
        $data = [];
        if ($request->user()->can(['reports.view', 'jobs.moderate'])) {
            $data['reportCount'] = JobReport::whereNull('reviewed_at')->count();
        }
        if ($request->user()->can('subscriptions.manage')) {
            $data['paymentsToReview'] = JobOrder::whereNotNull('review_reason')->count();
        }

        if ($request->user()->can('employers.view')) {
            $pending = Employer::where('status', EmployerStatus::Pending);
            $data['companyCount'] = $pending->count();
            $data['companies'] = $pending->oldest('updated_at')->oldest('id')->limit(5)->get();
            $data['activeCount'] = Employer::where('status', EmployerStatus::Active)->count();
        }

        if ($request->user()->can(['jobs.view', 'jobs.moderate', 'employers.view'])) {
            $pending = JobListing::where('status', ListingStatus::Pending)->has('employer');
            $data['jobCount'] = $pending->count();
            $data['jobs'] = $pending->with('employer')->oldest('submitted_at')->oldest('id')->limit(5)->get();
            $data['liveCount'] = JobListing::visible()->count();
            $data['recentJobs'] = JobListing::visible()->with('employer')->latest('published_at')->latest('id')->limit(5)->get();
        }

        return view('admin.dashboard', $data);
    }

    public function companies(Request $request): View
    {
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $status = EmployerStatus::tryFrom($request->string('status')->toString());
        $companies = Employer::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%$search%")
                ->orWhereLike('website', "%$search%")
                ->orWhereHas('user', fn ($q) => $q->whereLike('email', "%$search%"))))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByRaw("case when status = 'pending' then updated_at end")
            ->latest('updated_at')->latest('id')->paginate(15)->withQueryString();

        return view('admin.index', [
            'companies' => $companies, 'search' => $search, 'status' => $status, 'statuses' => EmployerStatus::cases(),
        ]);
    }

    public function company(Employer $company, Request $request): View
    {
        $jobs = $request->user()->can(['jobs.moderate', 'jobs.view'])
            ? $company->jobListings()->chaperone()->where('status', '!=', ListingStatus::Draft)
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")
                ->latest('updated_at')->latest('id')->paginate(10) : null;

        return view('admin.company', [
            'company' => $company,
            'publicProfile' => $company->status === EmployerStatus::Active && $company->publicOpenings()->exists(),
            'jobs' => $jobs,
            'reviews' => $company->reviews()->with('reviewer')->latest('id')->get(),
            'version' => ReviewSubmission::version($company),
        ]);
    }

    public function reviewCompany(Employer $company, Request $request, ReviewSubmission $review): RedirectResponse
    {
        $review->handle($request, $company);

        return to_route('admin.companies.show', $company)->with('notice', match ($request->input('action')) {
            'approve' => 'Company approved. Pending jobs still need individual review.',
            'reject' => 'Company returned for changes. The employer can see your feedback.',
            'suspend' => 'Company suspended. Its jobs are hidden from the board.',
            'reinstate' => 'Company reinstated. Only unexpired published jobs are visible again.',
        });
    }

    public function listings(Request $request): View
    {
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $status = ListingStatus::tryFrom($request->string('status')->toString());
        $live = $request->input('status') === 'live';
        $listings = JobListing::with('employer')->has('employer')->where('status', '!=', ListingStatus::Draft)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('title', "%$search%")
                ->orWhereLike('city', "%$search%")
                ->orWhereHas('employer', fn ($q) => $q->whereLike('name', "%$search%"))))
            ->when($live, fn ($q) => $q->visible())
            ->when($status, fn ($q) => $q->whereRaw(JobListing::STATUS_SQL.' = ?', [now(), $status->value]))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByRaw("case when status = 'pending' then submitted_at end")
            ->latest('updated_at')->latest('id')->paginate(15)->withQueryString();

        return view('admin.index', [
            'listings' => $listings, 'live' => $live, 'search' => $search, 'status' => $status,
            'statuses' => array_filter(ListingStatus::cases(), fn ($s) => $s !== ListingStatus::Draft),
        ]);
    }

    public function listing(JobListing $listing): View
    {
        abort_if($listing->status === ListingStatus::Draft || ! $listing->employer, 404);

        return view('admin.listing', [
            'job' => $listing,
            'company' => $listing->employer,
            'reviews' => $listing->reviews()->with('reviewer')->latest('id')->get(),
            'version' => ReviewSubmission::version($listing->employer, $listing),
        ]);
    }

    public function reviewListing(JobListing $listing, Request $request, ReviewSubmission $review): RedirectResponse
    {
        abort_if($listing->status === ListingStatus::Draft || ! $listing->employer, 404);
        $review->handle($request, $listing->employer, $listing);

        return to_route('admin.listings.show', $listing)->with('notice', match ($request->input('action')) {
            'publish' => 'Job published. Its free '.JobListing::termDays().'-day term has started.',
            'reject' => 'Job returned for changes. The employer can see your feedback.',
            'close' => 'Listing closed and removed from the board.',
        });
    }
}
