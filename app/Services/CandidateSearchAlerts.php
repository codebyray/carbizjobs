<?php

namespace App\Services;

use App\Actions\SearchCandidates;
use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\CandidateProfile;
use App\Models\CandidateSearch;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\EarlyCareer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CandidateSearchAlerts
{
    public function __construct(private SearchCandidates $search) {}

    public function allowed(User $viewer, CandidateSearch $saved): bool
    {
        // Horizon can reuse the console request across changes to directory and billing settings.
        request()->attributes->remove(PlatformSetting::class);
        if ($viewer->id !== $saved->user_id || ! PlatformSetting::option('candidate_directory')
            || ! NoticeTopic::CandidateMatches->allowed($viewer)) {
            return false;
        }
        $company = $viewer->employers()->where('status', EmployerStatus::Active)->find($saved->employer_id);

        return $company && (new CompanyEntitlements($company))->allows('advanced_search');
    }

    // Both the settings form and the worker hold the search lock until state and notices commit.
    public function configure(CandidateSearch $saved, User $viewer, string $frequency): void
    {
        if ($frequency === 'off') {
            DB::table('candidate_search_matches')->where('candidate_search_id', $saved->id)->delete();
        } elseif (! $saved->next_check_at) {
            $this->sync($saved, $viewer, null);
        } elseif ($saved->frequency === $frequency) {
            return;
        }

        $saved->frequency = $frequency;
        $this->schedule($saved);
    }

    private function schedule(CandidateSearch $saved): void
    {
        $saved->next_check_at = match ($saved->frequency) {
            'instant' => now()->addMinute()->startOfMinute(),
            'daily' => now()->addDay(),
            'weekly' => now()->addWeek(),
            'off' => null,
        };
        $saved->save();
    }

    public function check(CandidateSearch $saved, User $viewer): void
    {
        if (! $this->allowed($viewer, $saved)) {
            $this->configure($saved, $viewer, 'off');

            return;
        }

        $batch = (string) Str::uuid();
        [$new, $updated] = $this->sync($saved, $viewer, $batch);
        $this->schedule($saved);
        if ($new + $updated > 0) {
            NoticeCenter::send($viewer, NoticeTopic::CandidateMatches, 'Candidate search activity',
                "Your saved search found $new new and $updated updated matches. Sign in to review available profiles.",
                'employer.search.matches', ['search' => $saved->id, 'batch' => $batch], 'matches:'.$batch);
        }
    }

    public function current(User $viewer, int $search, string $batch): bool
    {
        $saved = CandidateSearch::where('user_id', $viewer->id)->find($search);

        return $saved && $saved->frequency !== 'off' && $this->allowed($viewer, $saved)
            && $this->results($saved, $viewer, $batch)->exists();
    }

    public function results(CandidateSearch $saved, User $viewer, ?string $batch = null): Builder
    {
        $profiles = $this->search->results($viewer, $saved->filters)
            ->whereDoesntHave('contactRequests', fn ($q) => $q->where('sender_id', $viewer->id)->where('status', 'blocked'));

        if ($batch !== null) {
            $profiles->whereIn('id', DB::table('candidate_search_matches')->where('candidate_search_id', $saved->id)
                ->where('batch', $batch)->select('candidate_profile_id'));
        }

        return $profiles;
    }

    private function sync(CandidateSearch $saved, User $viewer, ?string $batch): array
    {
        $new = $updated = 0;
        $matches = DB::table('candidate_search_matches')->where('candidate_search_id', $saved->id);
        $profiles = $this->results($saved, $viewer)->reorder();
        if ($batch !== null) {
            (clone $matches)->whereNotIn('candidate_profile_id', (clone $profiles)->select('id'))->delete();
        }

        $profiles->chunkById(250, function ($chunk) use ($matches, $batch, $saved, &$new, &$updated) {
            $previous = (clone $matches)->whereIn('candidate_profile_id', $chunk->modelKeys())
                ->pluck('fingerprint', 'candidate_profile_id');
            $changes = [];
            foreach ($chunk as $profile) {
                $fingerprint = $this->fingerprint($profile);
                if ($previous->get($profile->id) === $fingerprint) {
                    continue;
                }
                $previous->has($profile->id) ? $updated++ : $new++;
                $changes[] = [
                    'candidate_search_id' => $saved->id, 'candidate_profile_id' => $profile->id,
                    'fingerprint' => $fingerprint, 'batch' => $batch,
                ];
            }
            if ($changes) {
                DB::table('candidate_search_matches')->upsert($changes, ['candidate_search_id', 'candidate_profile_id'], ['fingerprint', 'batch']);
            }
        });

        return [$new, $updated];
    }

    private function fingerprint(CandidateProfile $profile): string
    {
        // Ignore timestamps, hidden edits and the employer's own bookmark activity.
        $fields = $profile->only(['display_name', 'handle', 'headline', 'city', 'state_code',
            'workplace', 'availability', ...array_keys(SearchCandidates::FIELDS)]);
        if ($profile->career_stage) {
            $fields += $profile->only([...EarlyCareer::SUMMARY, ...SearchCandidates::TIMING]);
        }
        $fields['certifications'] = $profile->certifications
            ->map(fn ($cert) => [$cert->shared_label, (bool) $cert->document_reviewed])->sort()->values()->all();

        return hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    }
}
