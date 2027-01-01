<?php

namespace App\Http\Controllers\Employer;

use App\Actions\SearchCandidates;
use App\Models\CandidateSearch;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Services\CandidateRecommendations;
use App\Services\CandidateSearchAlerts;
use App\Services\RecruitingTools;
use App\Support\ContactOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CandidateSearchController
{
    public function recommendations(Request $request, CandidateRecommendations $recommendations): View
    {
        abort_unless(PlatformSetting::option('candidate_directory'), 404);
        $input = $request->validate(['company' => 'nullable|integer|min:1', 'job' => 'nullable|integer|min:1']);
        $viewer = $request->user();
        $tools = new RecruitingTools($viewer, $input['company'] ?? null);
        if (! $tools->allows('advanced_search')) {
            return view('employer.search.index', compact('tools'));
        }

        $company = $tools->company;
        $active = JobListing::visible()->where('employer_id', $company->id);
        $jobs = (clone $active)->orderBy('title')->orderBy('id')->get(['id', 'title', 'city', 'state_code']);
        $job = isset($input['job']) ? $active->findOrFail($input['job']) : $active->find($jobs->first()?->id);
        $filters = array_intersect_key(SearchCandidates::filters($request), SearchCandidates::EARLY + SearchCandidates::MONTHS);
        $profiles = $job ? $recommendations->forListing($viewer, $job, $filters) : new Collection;
        $profiles->loadCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)]);
        $contactOptions = ContactOptions::forProfiles($viewer, $profiles->modelKeys(), companyId: $company->id);

        return view('employer.search.recommendations', compact('tools', 'company', 'jobs', 'job', 'profiles', 'contactOptions', 'filters'));
    }

    public function index(Request $request, SearchCandidates $search): View
    {
        abort_unless(PlatformSetting::option('candidate_directory'), 404);
        $input = $request->validate(['company' => 'nullable|integer|min:1', 'page' => 'nullable|integer|between:1,100000']);
        $viewer = $request->user();
        $tools = new RecruitingTools($viewer, $input['company'] ?? null);
        if (! $tools->allows('advanced_search')) {
            return view('employer.search.index', compact('tools'));
        }

        $filters = SearchCandidates::filters($request);
        $companyId = $tools->company->id;
        $query = ['company' => $companyId] + $filters;
        $profiles = $search->results($viewer, $filters)->paginate(12)->appends($query);
        $profiles->getCollection()->loadCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)]);
        $contactOptions = ContactOptions::forProfiles($viewer, $profiles->modelKeys(), companyId: $companyId);

        return view('employer.search.index', compact('tools', 'profiles', 'filters', 'query', 'contactOptions') + [
            'states' => State::orderBy('name')->pluck('name', 'code'),
            'searches' => CandidateSearch::where('user_id', $viewer->id)->where('employer_id', $companyId)->orderBy('name')->get(),
            'lists' => $tools->allows('bulk_actions') ? $viewer->candidateShortlists()->orderBy('name_key')->get() : collect(),
        ]);
    }

    public function matches(Request $request, int $search, string $batch, CandidateSearchAlerts $alerts): View
    {
        $viewer = $request->user();
        $saved = CandidateSearch::where('user_id', $viewer->id)->where('frequency', '!=', 'off')->findOrFail($search);
        abort_unless($alerts->allowed($viewer, $saved), 404);
        $company = $viewer->employers()->findOrFail($saved->employer_id);
        $profiles = $alerts->results($saved, $viewer, $batch)->paginate(12);
        $profiles->getCollection()->loadCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)]);
        $contactOptions = ContactOptions::forProfiles($viewer, $profiles->modelKeys(), companyId: $company->id);

        return view('employer.search.matches', compact('saved', 'profiles', 'company', 'contactOptions'));
    }

    public function frequency(Request $request, int $search, CandidateSearchAlerts $alerts): RedirectResponse
    {
        $viewer = $request->user();
        $input = $request->validate(['frequency' => ['required', Rule::in(array_keys(CandidateSearch::FREQUENCIES))]]);
        $saved = DB::transaction(function () use ($viewer, $search, $input, $alerts) {
            $saved = CandidateSearch::where('user_id', $viewer->id)->lockForUpdate()->findOrFail($search);
            abort_unless($input['frequency'] === 'off' || $alerts->allowed($viewer, $saved), 403);
            $alerts->configure($saved, $viewer, $input['frequency']);

            return $saved;
        });

        return to_route('employer.search.index', ['company' => $saved->employer_id] + $saved->filters)
            ->with('notice', $saved->frequency === 'off' ? 'Search alerts turned off.' : 'Search alerts updated.');
    }

    public function store(Request $request, CandidateSearchAlerts $alerts): RedirectResponse
    {
        abort_unless(PlatformSetting::option('candidate_directory'), 404);
        $input = $request->validate(['company' => 'required|integer|min:1', 'name' => 'required|string|max:60',
            'frequency' => ['sometimes', Rule::in(array_keys(CandidateSearch::FREQUENCIES))]]);
        $viewer = $request->user();
        $tools = new RecruitingTools($viewer, $input['company']);
        abort_unless($tools->allows('advanced_search'), 403);
        $filters = SearchCandidates::filters($request);
        $name = Str::squish($input['name']);
        DB::transaction(function () use ($viewer, $tools, $filters, $name, $input, $alerts) {
            User::lockForUpdate()->findOrFail($viewer->id);
            $keys = ['user_id' => $viewer->id, 'employer_id' => $tools->company->id];
            if ($name === '' || CandidateSearch::where($keys)->where('name', $name)->exists()) {
                throw ValidationException::withMessages(['name' => 'Choose a unique name for this search.']);
            }
            if (CandidateSearch::where($keys)->count() >= 50) {
                throw ValidationException::withMessages(['name' => 'Remove a saved search before adding another. Each company can have 50.']);
            }
            $saved = CandidateSearch::forceCreate($keys + compact('name', 'filters'));
            if (($input['frequency'] ?? 'off') !== 'off') {
                $alerts->configure($saved, $viewer, $input['frequency']);
            }
        });

        return to_route('employer.search.index', ['company' => $tools->company->id] + $filters)->with('notice', 'Candidate search saved.');
    }

    public function destroy(Request $request, int $search): RedirectResponse
    {
        $saved = CandidateSearch::where('user_id', $request->user()->id)->findOrFail($search);
        $tools = new RecruitingTools($request->user(), $saved->employer_id);
        abort_unless($tools->allows('advanced_search'), 403);
        $saved->delete();

        return to_route('employer.search.index', ['company' => $tools->company->id])->with('notice', 'Saved search removed.');
    }
}
