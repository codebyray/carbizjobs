<?php

namespace App\Services;

use App\Models\User;
use App\Support\JobSearch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecommendationHistory
{
    public static function recordBoardSearch(User $user, array $input): void
    {
        try {
            self::record($user, JobSearch::criteria($input));
        } catch (ValidationException) {
            // An obsolete board filter should not prevent searching.
        }
    }

    public static function record(User $user, array $criteria): void
    {
        if (! $criteria) {
            return;
        }

        DB::transaction(function () use ($user, $criteria) {
            // Recheck consent in case a second tab just disabled history.
            $candidate = User::lockForUpdate()->findOrFail($user->id);
            if (! ($candidate->recommendation_preferences['use_history'] ?? false)) {
                return;
            }

            $candidate->recommendation_searches = collect($candidate->recommendation_searches)
                ->reject(fn ($entry) => $entry === $criteria)
                ->prepend($criteria)->take(3)->values()->all();
            $candidate->save();
        });
    }
}
