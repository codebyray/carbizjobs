<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Models\PlatformSetting;
use App\Models\SavedCandidate;
use App\Models\User;
use App\Services\CompanyEntitlements;
use App\Services\VerificationEngagement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BulkShortlist
{
    public function handle(Request $request): string
    {
        $data = $request->validate([
            'company' => 'required|integer|min:1',
            'source' => 'required|in:search,shortlist',
            'operation' => 'required|in:save,add,remove',
            'target' => 'required_unless:operation,save|nullable|integer|min:1',
            'picked' => 'required|array|list|min:1|max:12',
            'picked.*' => 'required|integer|min:1|distinct',
            'versions' => 'required_if:source,shortlist|array|max:12',
            'versions.*' => 'integer|min:1',
        ]);
        $fromSearch = $data['source'] === 'search';
        $operation = $data['operation'];
        if (($fromSearch && $operation === 'remove') || (! $fromSearch && $operation === 'save')) {
            throw ValidationException::withMessages(['operation' => 'Choose a valid shortlist action.']);
        }

        [$changed, $created] = DB::transaction(function () use ($request, $data, $fromSearch, $operation) {
            $created = [];
            $viewer = User::lockForUpdate()->findOrFail($request->user()->id);
            $company = $viewer->employers()->where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($data['company']);
            $access = new CompanyEntitlements($company);
            abort_unless($access->allows('bulk_actions'), 403);
            $list = $operation === 'save' ? null : $viewer->candidateShortlists()->lockForUpdate()->findOrFail($data['target']);
            $ids = $data['picked'];
            if ($fromSearch) {
                abort_unless(PlatformSetting::option('candidate_directory'), 404);
                abort_unless($access->allows('advanced_search'), 403);
                $profiles = SearchCandidates::directory($viewer)->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id');
                abort_unless($profiles->count() === count($ids), 404);
                $entries = $profiles->map(fn ($id) => $viewer->savedCandidates()->firstOrCreate(['candidate_profile_id' => $id]));
                $created = $entries->where('wasRecentlyCreated', true)->pluck('candidate_profile_id')->all();
            } else {
                $entries = SavedCandidate::accessibleTo($viewer)->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
                abort_unless($entries->count() === count($ids), 404);
                foreach ($entries as $entry) {
                    if ($entry->revision !== (int) ($data['versions'][$entry->id] ?? 0)) {
                        throw ValidationException::withMessages(['picked' => 'A candidate changed. Reload before updating the list.']);
                    }
                }
            }
            if (! $list) {
                return [count($created), $created];
            }

            $keys = $entries->pluck('id')->all();
            $changed = $operation === 'remove'
                ? $list->entries()->whereKey($keys)->pluck('saved_candidates.id')->all()
                : $list->entries()->syncWithoutDetaching($keys)['attached'];
            if ($operation === 'remove') {
                $list->entries()->detach($changed);
            }
            $viewer->savedCandidates()->whereKey($changed)->increment('revision');

            return [count($changed), $created];
        }, 3);

        if ($created) {
            VerificationEngagement::interaction($request->user(), 'save', $created);
        }

        if (! $changed) {
            return 'No changes needed. Your selections are already up to date.';
        }

        return $changed.' '.Str::plural('candidate', $changed).' '.match ($operation) {
            'save' => 'saved.',
            'add' => 'added to the shortlist.',
            'remove' => 'removed from the list. Saved profiles and notes were kept.',
        };
    }
}
