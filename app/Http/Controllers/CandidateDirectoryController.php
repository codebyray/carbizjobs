<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\PlatformSetting;
use App\Models\State;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class CandidateDirectoryController
{
    public function __invoke(Request $request): View
    {
        abort_unless(PlatformSetting::option('candidate_directory'), 404);
        $input = function (string $key) use ($request): string {
            $value = $request->query($key);

            return is_string($value) ? trim(mb_substr($value, 0, 100)) : '';
        };
        $search = $input('q');
        $city = $input('city');
        $state = strtoupper($input('state'));
        $workplace = $input('workplace');
        $availability = $input('availability');
        $escape = fn ($value) => '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $profiles = CandidateProfile::visibleTo($request->user())->where('discoverable', true)
            ->when($state !== '', fn ($q) => $q->where('state_code', $state))
            ->when($city !== '', fn ($q) => $q->whereRaw("city LIKE ? ESCAPE '!'", [$escape($city)]))
            ->when($availability !== '', fn ($q) => $q->where('availability', $availability))
            ->when($workplace !== '', fn ($q) => $q->where('workplace', $workplace));
        // Only explicitly displayed fields participate. Never match hidden history or account information.
        foreach (preg_split('/\s+/u', $search, 8, PREG_SPLIT_NO_EMPTY) as $term) {
            $profiles->where(function ($q) use ($escape, $term) {
                foreach (['display_name', 'headline', 'skills', 'specialties', 'target_roles', 'credentials', 'handle'] as $column) {
                    $q->orWhereRaw("$column LIKE ? ESCAPE '!'", [$escape($column === 'handle' ? ltrim($term, '@') : $term)]);
                }
            });
        }

        return view('candidate.profile.directory', [
            'profiles' => $profiles->select('handle', 'display_name', 'headline', 'city', 'state_code', 'skills', 'photo', 'visibility', 'availability', 'workplace')
                ->orderBy('display_name')->orderBy('id')->paginate(12)->withQueryString(),
            'states' => State::orderBy('name')->pluck('name', 'code'),
            'filters' => compact('search', 'city', 'state', 'workplace', 'availability'),
        ]);
    }
}
