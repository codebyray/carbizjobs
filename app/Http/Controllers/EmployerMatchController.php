<?php

namespace App\Http\Controllers;

use App\Services\EmployerDiscoveryTraffic;
use App\Services\JobRecommendations;
use App\Support\EmployerDiscovery;
use App\Support\JobFacets;
use App\Support\WorkplaceProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EmployerMatchController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $criteria = new EmployerDiscovery($user->recommendation_preferences['employers'] ?? []);
        $feed = new JobRecommendations($user, new JobFacets([]));
        $jobs = $feed->employers($criteria);
        $follows = $user->can('job-alerts.own.view')
            ? $user->employerFollows()->whereIn('employer_id', $jobs->pluck('employer_id'))->get()->keyBy('employer_id')
            : collect();
        $personalized = $feed->personalized || $criteria->filters || $jobs->contains(fn ($job) => $job->relevance > 0);

        $discoverySource = $personalized ? 'employer_matches' : 'employer_recent';
        EmployerDiscoveryTraffic::shown($request, $discoverySource, $jobs);

        return response()->view('candidate.employer-matches', compact('jobs', 'criteria', 'follows', 'personalized', 'discoverySource'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'verified' => ['sometimes', 'accepted'],
            'rating' => ['nullable', 'string', Rule::in(array_keys(EmployerDiscovery::RATINGS))],
            'climate' => ['nullable', 'string', Rule::in(array_keys(WorkplaceProfile::CLIMATES))],
            'features' => ['sometimes', 'array', 'list', 'max:'.count(array_merge(...array_values(WorkplaceProfile::FEATURES)))],
            'features.*' => ['string', 'distinct', Rule::in(array_keys(array_merge(...array_values(WorkplaceProfile::FEATURES))))],
        ]);
        if (isset($data['verified'])) {
            $data['verified'] = '1';
        }
        $saved = DB::transaction(function () use ($request, $data) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $preferences = $user->recommendation_preferences ?? [];
            $preferences['employers'] = (new EmployerDiscovery($data))->filters;
            $user->recommendation_preferences = $preferences;
            if (strlen($user->getAttributes()['recommendation_preferences']) > 65535) {
                throw ValidationException::withMessages(['preferences' => 'Please shorten the lists in your job preferences.']);
            }
            $user->save();

            return $user;
        });
        $request->user()->setRawAttributes($saved->getAttributes(), sync: true);

        return to_route('candidate.employers.index')->with('notice', 'Employer preferences saved.');
    }
}
