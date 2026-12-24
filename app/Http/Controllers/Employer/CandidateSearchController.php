<?php

namespace App\Http\Controllers\Employer;

use App\Actions\SearchCandidates;
use App\Models\CandidateSearch;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Services\RecruitingTools;
use App\Support\ContactOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CandidateSearchController
{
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
        $contactOptions = ContactOptions::forProfiles($viewer, $profiles->modelKeys());
        if ($contactOptions) {
            $contactOptions['companies'] = $contactOptions['companies']->where('id', $companyId);
        }

        return view('employer.search.index', compact('tools', 'profiles', 'filters', 'query', 'contactOptions') + [
            'states' => State::orderBy('name')->pluck('name', 'code'),
            'searches' => CandidateSearch::where('user_id', $viewer->id)->where('employer_id', $companyId)->orderBy('name')->get(),
            'lists' => $tools->allows('bulk_actions') ? $viewer->candidateShortlists()->orderBy('name_key')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PlatformSetting::option('candidate_directory'), 404);
        $input = $request->validate(['company' => 'required|integer|min:1', 'name' => 'required|string|max:60']);
        $viewer = $request->user();
        $tools = new RecruitingTools($viewer, $input['company']);
        abort_unless($tools->allows('advanced_search'), 403);
        $filters = SearchCandidates::filters($request);
        $name = Str::squish($input['name']);
        DB::transaction(function () use ($viewer, $tools, $filters, $name) {
            User::lockForUpdate()->findOrFail($viewer->id);
            $keys = ['user_id' => $viewer->id, 'employer_id' => $tools->company->id];
            if ($name === '' || CandidateSearch::where($keys)->where('name', $name)->exists()) {
                throw ValidationException::withMessages(['name' => 'Choose a unique name for this search.']);
            }
            if (CandidateSearch::where($keys)->count() >= 50) {
                throw ValidationException::withMessages(['name' => 'Remove a saved search before adding another. Each company can have 50.']);
            }
            CandidateSearch::forceCreate($keys + compact('name', 'filters'));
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
