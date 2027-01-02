<?php

namespace App\Http\Controllers;

use App\Models\CandidateCertification;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Services\AutomotiveMatch;
use App\Services\JobRecommendations;
use App\Services\RecommendationHistory;
use App\Support\AutomotiveDetails;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\JobSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RecommendationController
{
    public function index(Request $request): View
    {
        $preferences = $request->user()->recommendation_preferences ?? [];
        $facets = new JobFacets([]);
        $feed = new JobRecommendations($request->user(), $facets);

        return view('candidate.recommendations', [
            'preferences' => $preferences, 'facets' => $facets, 'feed' => $feed,
            'direct' => $feed->direct(), 'partners' => $feed->partners(),
        ]);
    }

    public function preferences(Request $request): View
    {
        $user = $request->user();

        return view('candidate.recommendation-preferences', [
            'preferences' => $user->recommendation_preferences ?? [],
            'searches' => $user->recommendation_searches ?? [],
            'hidden' => DB::table('dismissed_jobs')->where('user_id', $user->id)->count(),
            'facets' => new JobFacets([]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $facets = new JobFacets([]);
        $request->merge(AutomotiveDetails::input($request->only(AutomotiveMatch::DETAILS)));
        $data = $request->validate([
            ...AutomotiveMatch::rules(),
            'location' => ['nullable', 'string', 'max:100'],
            'radius' => ['nullable', 'integer', Rule::in(JobLocation::DISTANCES)],
            'categories' => ['sometimes', 'array', 'list', 'max:10'],
            'categories.*' => ['string', 'distinct', Rule::in(array_keys($facets->options['category']))],
            'workplace' => ['nullable', 'string', Rule::in(array_keys($facets->options['workplace']))],
            'use_history' => ['sometimes', 'boolean'],
        ]);

        $data['use_history'] = $request->boolean('use_history');
        $saved = DB::transaction(function () use ($request, $data) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            if (isset($user->recommendation_preferences['employers'])) {
                $data['employers'] = $user->recommendation_preferences['employers'];
            }
            $user->recommendation_preferences = CandidateCertification::withoutManaged($data, $user->certifications()->get(['name', 'kind']));
            // JSON escaping and encryption can expand long, non-ASCII lists beyond a MySQL TEXT column.
            if (strlen($user->getAttributes()['recommendation_preferences']) > 65535) {
                throw ValidationException::withMessages(['preferences' => 'Please shorten the lists in your automotive experience.']);
            }
            if (! $data['use_history']) {
                $user->recommendation_searches = null;
            }
            $user->save();

            return $user;
        });
        $request->user()->setRawAttributes($saved->getAttributes(), sync: true);

        return to_route('candidate.recommendations.index')->with('notice', 'Recommendation preferences saved.');
    }

    public function search(Request $request): RedirectResponse
    {
        $criteria = JobSearch::criteria($request->only('q', 'location', 'radius'));
        RecommendationHistory::record($request->user(), $criteria);

        return to_route('jobs.index', $criteria);
    }

    public function clearHistory(Request $request): RedirectResponse
    {
        $request->user()->newQuery()->whereKey($request->user()->id)->update(['recommendation_searches' => null]);

        return back()->with('notice', 'Recent searches cleared.');
    }

    public function dismiss(Request $request, string $kind, int $id): RedirectResponse
    {
        $direct = $kind === 'direct';
        $target = ['user_id' => $request->user()->id, $direct ? 'job_listing_id' : 'external_job_id' => $id];
        if ($request->isMethod('delete')) {
            DB::table('dismissed_jobs')->where($target)->delete();

            return back()->with('notice', 'Job restored to recommendations.');
        }

        ($direct ? JobListing::visible() : ExternalJob::visible())->findOrFail($id);
        DB::table('dismissed_jobs')->insertOrIgnore($target);

        return back()->with('dismissed', [$kind, $id]);
    }

    public function restore(Request $request): RedirectResponse
    {
        DB::table('dismissed_jobs')->where('user_id', $request->user()->id)->delete();

        return back()->with('notice', 'Hidden jobs can appear in your recommendations again.');
    }
}
