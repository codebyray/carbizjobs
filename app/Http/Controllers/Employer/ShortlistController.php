<?php

namespace App\Http\Controllers\Employer;

use App\Actions\BulkShortlist;
use App\Actions\SearchCandidates;
use App\Models\CandidateProfile;
use App\Models\CandidateShortlist;
use App\Models\PlatformSetting;
use App\Models\SavedCandidate;
use App\Models\User;
use App\Services\RecruitingTools;
use App\Services\SourcingAttribution;
use App\Services\VerificationEngagement;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ShortlistController
{
    public function index(Request $request): View|RedirectResponse
    {
        $viewer = $request->user();
        $filters = $request->validate([
            'company' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:100',
            'list' => ['nullable', 'string', 'regex:/^(unfiled|[1-9][0-9]{0,17})$/D'],
            'availability' => ['nullable', Rule::in(array_keys(CandidateProfile::AVAILABILITY))],
            'workplace' => ['nullable', Rule::in(array_keys(CandidateProfile::WORKPLACES))],
            'sort' => 'nullable|in:recent,oldest',
        ]);
        $tools = new RecruitingTools($viewer, $filters['company'] ?? null);
        $lists = $viewer->candidateShortlists()->withCount([
            'entries' => fn ($entries) => $entries->accessibleTo($viewer),
        ])->orderBy('name_key')->get();
        $selection = $filters['list'] ?? null;
        $selected = $selection && $selection !== 'unfiled' ? $lists->firstWhere('id', (int) $selection) : null;
        abort_if($selection && $selection !== 'unfiled' && ! $selected, 404);

        $entries = SavedCandidate::accessibleTo($viewer);
        $total = (clone $entries)->count();
        $unfiled = (clone $entries)->doesntHave('shortlists')->count();
        if ($selected) {
            $entries->whereHas('shortlists', fn ($query) => $query->whereKey($selected->id));
        } elseif ($selection === 'unfiled') {
            $entries->doesntHave('shortlists');
        }

        $approved = CandidateProfile::approvedEmployer($viewer);
        $candidates = $entries->whereHas('profile', fn ($profiles) => $profiles
            ->when(str_starts_with($filters['q'] ?? '', '@'),
                fn ($q) => $q->where('handle', Str::lower(substr($filters['q'], 1))),
                fn ($q) => $q->matching($filters['q'] ?? '', $approved))
            ->when($filters['availability'] ?? null, fn ($q, $value) => $q->where('availability', $value))
            ->when($filters['workplace'] ?? null, fn ($q, $value) => $q->where('workplace', $value)))
            ->with(['shortlists:id,name', 'profile' => fn ($q) => $q->withBadges($approved)
                ->select('id', 'user_id', 'handle', 'display_name', 'headline', 'city', 'state_code', 'availability', 'workplace', 'skills', 'photo', 'discoverable')
                ->withCount(['portfolioProjects' => fn ($projects) => $projects->sharedWith($approved)])])
            ->orderBy('id', ($filters['sort'] ?? null) === 'oldest' ? 'asc' : 'desc')
            ->paginate(12)->appends($filters);

        if ($candidates->currentPage() > $candidates->lastPage()) {
            return to_route('employer.shortlists.index', $filters + ['page' => $candidates->lastPage()])->with('notice', session('notice'));
        }

        return view('employer.shortlists.index', compact('tools', 'candidates', 'lists', 'filters', 'selected', 'selection', 'total', 'unfiled'));
    }

    public function save(Request $request, string $handle): JsonResponse|RedirectResponse
    {
        $viewer = $request->user();
        if ($request->routeIs('employer.search.save')) {
            abort_unless(PlatformSetting::option('candidate_directory'), 404);
            $input = $request->validate(['company' => 'required|integer|min:1']);
            abort_unless((new RecruitingTools($viewer, $input['company']))->allows('advanced_search'), 403);
            $profiles = SearchCandidates::directory($viewer);
        } else {
            $profiles = CandidateProfile::visibleTo($viewer)->where('user_id', '!=', $viewer->id);
        }
        $profile = $profiles->where('handle', $handle)->firstOrFail();
        $entry = $viewer->savedCandidates()->firstOrCreate(['candidate_profile_id' => $profile->id]);
        if ($entry->wasRecentlyCreated) {
            VerificationEngagement::interaction($viewer, 'save', [$profile->id]);
            rescue(fn () => SourcingAttribution::engage($request->input('origin'), $viewer, $profile->id, 'saved'));
        }
        $message = $entry->wasRecentlyCreated ? 'Candidate saved to your shortlists.' : 'Candidate already saved.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return ($request->routeIs('employer.search.save') ? back() : redirect()->to($profile->url()))->with('notice', $message);
    }

    public function bulk(Request $request, BulkShortlist $bulk): RedirectResponse
    {
        $message = $bulk->handle($request);

        return back()->with('notice', $message);
    }

    public function createList(Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => 'required|string|max:60', 'company' => 'sometimes|integer|min:1']);
        $list = DB::transaction(fn () => $this->writeList($request->user(), $input['name']));

        return to_route('employer.shortlists.index', ['list' => $list->id] + Arr::only($input, ['company']))->with('notice', 'Shortlist created.');
    }

    public function renameList(Request $request, int $list): RedirectResponse
    {
        $name = $request->validate(['name' => 'required|string|max:60'])['name'];
        DB::transaction(fn () => $this->writeList($request->user(), $name, $list));

        return $this->returnToResults($request, 'Shortlist renamed.');
    }

    private function writeList(User $viewer, string $name, ?int $id = null): CandidateShortlist
    {
        User::whereKey($viewer->id)->lockForUpdate()->firstOrFail();
        $list = $id ? $viewer->candidateShortlists()->lockForUpdate()->findOrFail($id) : $viewer->candidateShortlists()->make();
        $list->name = Str::squish($name);
        $list->name_key = Str::lower($list->name);
        if ($list->name === '' || $viewer->candidateShortlists()->when($id, fn ($q) => $q->whereKeyNot($id))->where('name_key', $list->name_key)->exists()) {
            throw ValidationException::withMessages(['name' => 'Choose a unique shortlist name.']);
        }
        $list->saveOrFail();

        return $list;
    }

    public function deleteList(Request $request, int $list): RedirectResponse
    {
        $request->user()->candidateShortlists()->findOrFail($list)->delete();

        return to_route('employer.shortlists.index')->with('notice', 'Shortlist deleted. Saved candidates and notes were kept.');
    }

    public function update(Request $request, int $saved): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'note' => 'present|nullable|string|max:3000',
            'lists' => 'sometimes|array',
            'lists.*' => 'integer|min:1|distinct',
            'new_list' => 'nullable|string|max:60',
        ]);
        DB::transaction(function () use ($request, $saved, $data) {
            $viewer = $request->user();
            $entry = SavedCandidate::accessibleTo($viewer)->lockForUpdate()->findOrFail($saved);
            $this->checkRevision($entry, (int) $data['revision']);
            $ids = $data['lists'] ?? [];
            if (filled($data['new_list'] ?? null)) {
                $ids[] = $this->writeList($viewer, $data['new_list'])->id;
            }
            $owned = $viewer->candidateShortlists()->whereKey($ids)->lockForUpdate()->pluck('id');
            if ($owned->count() !== count($ids)) {
                throw ValidationException::withMessages(['lists' => 'A selected list is unavailable. Refresh and try again.']);
            }
            $entry->shortlists()->sync($owned->all());
            $entry->note = $data['note'];
            $entry->revision++;
            $entry->saveOrFail();
        });

        return $this->returnToResults($request, 'Lists and private note saved.');
    }

    public function remove(Request $request, int $saved): RedirectResponse
    {
        $revision = $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        DB::transaction(function () use ($request, $saved, $revision) {
            $entry = SavedCandidate::accessibleTo($request->user())->lockForUpdate()->findOrFail($saved);
            $this->checkRevision($entry, (int) $revision);
            $entry->delete();
        });

        return $this->returnToResults($request, 'Candidate removed from all shortlists.');
    }

    private function checkRevision(SavedCandidate $entry, int $revision): void
    {
        if ($entry->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'Another edit was saved. Reload before changing this candidate.']);
        }
    }

    private function returnToResults(Request $request, string $message): RedirectResponse
    {
        return to_route('employer.shortlists.index', Arr::only($request->query(), ['company', 'list', 'q', 'availability', 'workplace', 'sort', 'page']))->with('notice', $message);
    }
}
