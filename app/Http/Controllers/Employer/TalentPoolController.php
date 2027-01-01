<?php

namespace App\Http\Controllers\Employer;

use App\Models\Employer;
use App\Models\GeneralApplication;
use App\Models\TalentPool;
use App\Models\TalentPoolEntry;
use App\Models\User;
use App\Services\SourcingAttribution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TalentPoolController
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $filters = $request->validate([
            'company' => 'nullable|integer|min:1', 'pool' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:100', 'tag' => 'nullable|string|max:32',
            'source' => 'nullable|in:profile,application,general', 'page' => 'nullable|integer|between:1,100000',
        ]);
        $companies = Employer::hiringFor($viewer)->orderBy('name')->orderBy('id')->get(['id', 'name', 'user_id']);
        $company = isset($filters['company']) ? $companies->find($filters['company']) ?? abort(404) : $companies->first();
        $data = compact('companies', 'company', 'filters');
        if ($company) {
            $edit = $viewer->can('applications.own.update') && Employer::hiringFor($viewer, true)->whereKey($company)->exists();
            $pools = TalentPool::forCompany($company)->orderBy('name')->get();
            $pool = isset($filters['pool']) ? $pools->find($filters['pool']) ?? abort(404) : $pools->first();
            $query = TalentPoolEntry::visibleIn($viewer, $company);
            $counts = (clone $query)->selectRaw('talent_pool_id, count(*) as total')->groupBy('talent_pool_id')->pluck('total', 'talent_pool_id');
            $data += compact('edit', 'pools', 'pool', 'counts');
            if ($pool) {
                $query->where('talent_pool_id', $pool->id)
                    ->when($filters['source'] ?? null, fn ($q, $type) => $q->whereNotNull(match ($type) {
                        'profile' => 'candidate_profile_id', 'general' => 'general_application_id', 'application' => 'application_submission_id',
                    }))
                    ->when(filled($filters['tag'] ?? null), fn ($q) => $q->whereJsonContains('tags', Str::lower($filters['tag'])))
                    ->with([
                        'profile' => fn ($q) => $q->select('id', 'user_id', 'display_name', 'handle', 'headline', 'city', 'state_code')
                            ->withCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)]),
                        'submission' => fn ($q) => $q->select('id', 'applicant', 'job_title')
                            ->withCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)]),
                        'generalApplication:id,applicant',
                    ]);
                if (filled($filters['q'] ?? null)) {
                    // Quick Apply names are encrypted. Never copy them into a pool index.
                    $ids = (clone $query)->lazyById(100)->filter(fn ($entry) => Str::contains(
                        $entry->displayName().' '.($entry->profile?->headline ?? $entry->submission?->job_title ?? $entry->generalApplication?->applicant['positions']),
                        $filters['q'], ignoreCase: true
                    ))->pluck('id')->all();
                    $query->whereIntegerInRaw('id', $ids);
                }
                $data['entries'] = $query->with('editor:id,name')->latest('updated_at')->latest('id')->paginate(12)
                    ->appends(['company' => $company->id, 'pool' => $pool->id] + $filters);
            }
        }

        return response()->view('employer.pools.index', $data)->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:60']);
        $pool = DB::transaction(fn () => $this->writePool(
            Employer::hiringFor($request->user(), true)->lockForUpdate()->findOrFail($company), $data['name']
        ));

        return to_route('employer.pools.index', ['company' => $company, 'pool' => $pool->id])->with('notice', 'Talent pool created.');
    }

    public function rename(Request $request, int $company, int $pool): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:60', 'revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $company, $pool, $data) {
            $business = $this->ownedCompany($request->user(), $company);
            $current = TalentPool::forCompany($business)->lockForUpdate()->findOrFail($pool);
            $this->checkRevision($current, $data['revision']);
            $this->writePool($business, $data['name'], $current);
        });

        return back()->with('notice', 'Talent pool renamed.');
    }

    public function destroy(Request $request, int $company, int $pool): RedirectResponse
    {
        $data = $request->validate(['revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $company, $pool, $data) {
            $business = $this->ownedCompany($request->user(), $company);
            $current = TalentPool::forCompany($business)->lockForUpdate()->findOrFail($pool);
            $this->checkRevision($current, $data['revision']);
            $current->delete();
        });

        return to_route('employer.pools.index', ['company' => $company])->with('notice', 'Talent pool deleted.');
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'origin' => 'nullable|string|max:2048', 'destination' => ['required', 'string', 'regex:/^[1-9][0-9]*:(new|[1-9][0-9]*)$/D', 'max:42'],
            'name' => 'nullable|string|max:60', 'source' => 'required|in:profile,application,general', 'id' => 'required|integer|min:1',
        ] + $this->detailRules());
        $viewer = $request->user();
        DB::transaction(function () use ($viewer, $data) {
            [$companyId, $poolId] = explode(':', $data['destination']);
            $company = Employer::hiringFor($viewer, true)->lockForUpdate()->findOrFail($companyId);
            $pool = $poolId === 'new' ? $this->writePool($company, $data['name'] ?? '')
                : TalentPool::forCompany($company)->lockForUpdate()->findOrFail($poolId);
            $profile = $data['source'] === 'profile';
            $source = match ($data['source']) {
                'profile' => TalentPoolEntry::prospects($viewer, $company),
                'application' => TalentPoolEntry::applicants($viewer, $company),
                'general' => GeneralApplication::receivedBy($viewer)->community()->where('employer_id', $company->id),
            };
            $source = $source->lockForUpdate()->findOrFail($data['id']);
            if ($pool->entries()->where('candidate_id', $source->user_id)->exists()) {
                throw ValidationException::withMessages(['destination' => 'This candidate is already in that pool. Choose another pool.']);
            }
            $entry = $pool->entries()->make();
            $entry->candidate_id = $source->user_id;
            $entry->candidate_profile_id = $profile ? $source->id : null;
            $entry->application_submission_id = $data['source'] === 'application' ? $source->id : null;
            $entry->general_application_id = $data['source'] === 'general' ? $source->id : null;
            $this->saveDetails($entry, $viewer, $data);
            if ($profile) {
                SourcingAttribution::engage($data['origin'] ?? null, $viewer, $source->id, 'pooled', $company);
            }
        });

        return back()->with('notice', 'Candidate added to talent pool.');
    }

    public function update(Request $request, int $company, int $entry): RedirectResponse
    {
        $data = $request->validate(['revision' => 'required|integer|min:1'] + $this->detailRules());
        DB::transaction(function () use ($request, $company, $entry, $data) {
            $current = $this->entryForEdit($request->user(), $company, $entry, $data['revision']);
            $this->saveDetails($current, $request->user(), $data);
        });

        return back()->with('notice', 'Tags and team note saved.');
    }

    public function remove(Request $request, int $company, int $entry): RedirectResponse
    {
        $data = $request->validate(['revision' => 'required|integer|min:1']);
        DB::transaction(fn () => $this->entryForEdit($request->user(), $company, $entry, $data['revision'])->delete());

        return back()->with('notice', 'Candidate removed from talent pool.');
    }

    private function entryForEdit(User $viewer, int $company, int $id, int $revision): TalentPoolEntry
    {
        $business = Employer::hiringFor($viewer, true)->lockForUpdate()->findOrFail($company);
        $entry = TalentPoolEntry::visibleIn($viewer, $business)->lockForUpdate()->findOrFail($id);
        $this->checkRevision($entry, $revision);

        return $entry;
    }

    private function ownedCompany(User $viewer, int $id): Employer
    {
        return Employer::hiringFor($viewer)->where('user_id', $viewer->id)->lockForUpdate()->findOrFail($id);
    }

    private function checkRevision(TalentPool|TalentPoolEntry $item, int $revision): void
    {
        if ($item->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'Someone changed this item. Refresh and review the latest version.']);
        }
    }

    private function writePool(Employer $company, string $name, ?TalentPool $pool = null): TalentPool
    {
        $name = Str::squish($name);
        $key = Str::lower($name);
        $existing = TalentPool::forCompany($company);
        if ($name === '' || $existing->when($pool, fn ($q) => $q->whereKeyNot($pool->id))->where('name_key', $key)->exists()) {
            throw ValidationException::withMessages(['name' => 'Choose a unique pool name for this company.']);
        }

        $pool ??= new TalentPool;
        $pool->employer_id = $company->id;
        $pool->owner_id = $company->user_id;
        $pool->name = $name;
        $pool->name_key = $key;
        $pool->revision = $pool->exists ? $pool->revision + 1 : 1;
        $pool->save();

        return $pool;
    }

    private function detailRules(): array
    {
        return ['tags' => 'nullable|string|max:340', 'note' => 'nullable|string|max:2000'];
    }

    private function saveDetails(TalentPoolEntry $entry, User $viewer, array $data): void
    {
        $tags = collect(explode(',', $data['tags'] ?? ''))->map(fn ($tag) => Str::lower(Str::squish($tag)))
            ->filter(fn ($tag) => $tag !== '')->uniqueStrict()->values();
        if ($tags->count() > 10 || $tags->contains(fn ($tag) => Str::length($tag) > 32)) {
            throw ValidationException::withMessages(['tags' => 'Use up to 10 tags of 32 characters each.']);
        }
        $entry->tags = $tags->all();
        $entry->note = $data['note'] ?? null;
        $entry->updated_by = $viewer->id;
        $entry->revision = $entry->exists ? $entry->revision + 1 : 1;
        $entry->save();
    }
}
