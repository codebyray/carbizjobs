<?php

namespace App\Http\Controllers\Employer;

use App\Actions\BulkListings;
use App\Enums\ListingStatus;
use App\Models\JobListing;
use App\Services\ListingMaintenance;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ListingHealthController
{
    public function index(Request $request): View
    {
        $filters = [
            'all' => 'All listings', 'broken' => 'Broken links', 'unverified' => 'Unverified links',
            'stale' => 'Needs confirmation', 'expiring' => 'Expires in 7 days', 'expired' => 'Expired',
            'automatic' => 'Auto-renewal on', 'draft' => 'Drafts', 'pending' => 'In review',
            'published' => 'Live on board', 'rejected' => 'Needs changes', 'archived' => 'Closed',
        ];
        $input = $request->validate([
            'filter' => ['nullable', 'string', Rule::in(array_keys($filters))],
            'company' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:100', 'import' => 'nullable|integer|min:1',
        ]);
        $filter = $input['filter'] ?? 'all';
        $companies = $request->user()->employers()->orderBy('name')->pluck('name', 'id');
        $base = JobListing::whereIn('employer_id', $companies->keys())
            ->when($input['company'] ?? null, fn ($q, $company) => $q->where('employer_id', $company))
            ->when($input['import'] ?? null, fn ($q, $batch) => $q->where('listing_import_id', $batch))
            ->when($input['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->whereLike('title', "%$term%")
                ->orWhereLike('city', "%$term%")->orWhereLike('state_code', "%$term%")));
        $live = (clone $base)->visible()->forHiring();
        $queries = [
            'broken' => (clone $live)->where('link_health', 'broken'),
            'stale' => ListingMaintenance::needingConfirmation(clone $live),
            'expiring' => (clone $live)->where('expires_at', '<=', now()->addWeek()),
            'automatic' => (clone $base)->where('auto_renew', true),
        ];
        $counts = array_map(fn ($query) => $query->count(), $queries);
        $query = $queries[$filter] ?? match ($filter) {
            'all' => $base,
            'published' => $live,
            'unverified' => $live->where('link_health', 'unverified'),
            default => $base->whereRaw(JobListing::STATUS_SQL.' = ?', [now(), ListingStatus::from($filter)->value]),
        };
        $listings = $query->with('employer')->orderByDesc('updated_at')->latest('id')->paginate(BulkListings::LIMIT)->withQueryString();
        $choices = $listings->getCollection()->mapWithKeys(fn ($job) => [$job->id => BulkListings::options($job, $request->user())]);
        $actions = array_intersect_key(BulkListings::LABELS, array_flip($choices->flatten()->all()));

        return view('employer.listings.health', compact('companies', 'listings', 'filters', 'filter', 'counts', 'choices', 'actions', 'input'));
    }

    public function update(Request $request, BulkListings $listings): RedirectResponse
    {
        return back()->with('notice', $listings->handle($request));
    }
}
