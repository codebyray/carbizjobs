<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Support\EarlyCareer;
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

        $approved = CandidateProfile::approvedEmployer($request->user());
        $reviewed = $approved && $request->boolean('reviewed');
        $profiles = CandidateProfile::visibleTo($request->user())->where('discoverable', true)
            ->withBadges($approved)
            ->when($reviewed, fn ($q) => $q->withReviewedCredential($approved))
            ->when($state !== '', fn ($q) => $q->where('state_code', $state))
            ->when($city !== '', fn ($q) => $q->whereRaw("city LIKE ? ESCAPE '!'", [$escape($city)]))
            ->when($availability !== '', fn ($q) => $q->where('availability', $availability))
            ->when($workplace !== '', fn ($q) => $q->where('workplace', $workplace));

        return view('candidate.profile.directory', [
            'profiles' => $profiles->matching($search, $approved)->select('id', 'user_id', 'handle', 'display_name', 'headline', 'city', 'state_code', 'skills', 'photo', 'visibility', 'availability', 'workplace', ...EarlyCareer::SUMMARY)
                ->withBookmark($request->user())->orderBy('display_name')->orderBy('id')->paginate(12)->withQueryString(),
            'states' => State::orderBy('name')->pluck('name', 'code'),
            'approved' => $approved,
            'filters' => compact('reviewed', 'search', 'city', 'state', 'workplace', 'availability'),
        ]);
    }
}
