<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\ProfessionalReferenceShare;
use App\Models\SkillEndorsement;
use App\Models\State;
use App\Models\User;
use App\Rules\PublicWebLink;
use App\Services\CandidatePhoto;
use App\Support\EarlyCareer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CandidateProfileController
{
    private function own(Request $request): CandidateProfile
    {
        return CandidateProfile::where('user_id', $request->user()->id)->firstOrFail();
    }

    public function edit(Request $request): View
    {
        return view('candidate.profile.edit', [
            'profile' => CandidateProfile::where('user_id', $request->user()->id)->first() ?? new CandidateProfile,
            'states' => State::orderBy('name')->pluck('name', 'code'),
        ]);
    }

    public function save(Request $request, CandidatePhoto $photos): RedirectResponse
    {
        $owner = $request->user();
        $profile = CandidateProfile::where('user_id', $owner->id)->first();
        if (! $profile && is_string($request->input('handle'))) {
            $request->merge(['handle' => Str::lower(Str::chopStart($request->input('handle'), '@'))]);
        }
        $required = $profile && $profile->visibility !== 'private' ? 'required' : 'nullable';
        $data = $request->validate([
            'revision' => 'required|integer|min:0',
            'handle' => $profile ? 'prohibited' : ['required', 'string', 'min:3', 'max:32', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D',
                Rule::notIn(['admin', 'support', 'help', 'carbizjobs', 'car-business-jobs', 'staff', 'jobs', 'candidate', 'candidates', 'employers', 'companies', 'settings', 'directory', 'preview']),
                'unique:candidate_profiles,handle'],
            'display_name' => 'required|string|max:80',
            'headline' => $required.'|string|max:120',
            'city' => 'nullable|string|max:80',
            'state_code' => 'nullable|string|size:2|exists:states,code',
            'intro' => $required.'|string|max:2000',
            'availability' => ['nullable', Rule::in(array_keys(CandidateProfile::AVAILABILITY))],
            'workplace' => ['nullable', Rule::in(array_keys(CandidateProfile::WORKPLACES))],
            'website' => ['nullable', 'string', 'max:500', new PublicWebLink],
            ...EarlyCareer::rules(),
            'experience' => 'nullable|array|max:12',
            'experience.*' => 'array:title,company,period,description,visible,show_company',
            'experience.*.title' => 'required|string|max:100',
            'experience.*.company' => 'nullable|string|max:120',
            'experience.*.period' => 'nullable|string|max:50',
            'experience.*.description' => 'nullable|string|max:800',
            'experience.*.visible' => 'sometimes|boolean',
            'experience.*.show_company' => 'sometimes|boolean',
            'photo' => 'nullable|file|max:5120|mimes:jpg,jpeg,png,webp|dimensions:min_width=100,min_height=100,max_width=4096,max_height=4096',
            'remove_photo' => 'sometimes|boolean',
        ] + array_fill_keys(array_keys(CandidateProfile::SECTIONS), 'nullable|string|max:1000'), [
            'handle.regex' => 'Use letters, numbers and single hyphens for your handle.',
            'handle.not_in' => 'This handle is reserved. Choose another one.',
            'experience.*.title.required' => 'Enter a title for each role or remove unused rows.',
        ]);

        $new = $request->hasFile('photo') ? $photos->store($request->file('photo')) : null;
        try {
            DB::transaction(function () use ($owner, $request, $data, $new) {
                User::lockForUpdate()->findOrFail($owner->id);
                $model = CandidateProfile::where('user_id', $owner->id)->lockForUpdate()->first() ?? new CandidateProfile;
                $this->checkRevision($model, $data['revision']);
                if (! $model->exists) {
                    $model->user_id = $owner->id;
                    $model->handle = $data['handle'];
                } else {
                    $model->revision++;
                }
                foreach (['display_name', 'headline', 'intro', 'city', 'state_code', 'workplace', 'availability', 'website', ...array_keys(CandidateProfile::SECTIONS)] as $field) {
                    $model->$field = $data[$field] ?? null;
                }
                EarlyCareer::apply($model, $data);
                $model->experience = array_values($data['experience'] ?? []);
                if ($new || $request->boolean('remove_photo')) {
                    if ($old = $model->photo) {
                        DB::afterCommit(fn () => Storage::disk('local')->delete($old));
                    }
                    $model->photo = $new;
                }
                $model->saveOrFail();
                if ($model->wasChanged(['skills', 'specialties', 'practical_skills', 'career_stage'])) {
                    SkillEndorsement::retireMissing($model);
                }
            });
        } catch (Throwable $e) {
            if ($new) {
                Storage::disk('local')->delete($new);
            }
            throw $e;
        }

        return to_route('candidate.profile.edit')->with('notice', 'Professional profile saved.');
    }

    public function visibility(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'visibility' => ['required', Rule::in(array_keys(CandidateProfile::VISIBILITY))],
            'discoverable' => 'sometimes|boolean',
            'indexable' => 'sometimes|boolean',
            'accepts_contact' => 'sometimes|boolean',
        ]);
        DB::transaction(function () use ($request, $data) {
            $profile = CandidateProfile::where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $this->checkRevision($profile, $data['revision']);
            $profile->visibility = $data['visibility'];
            if ($profile->visibility !== 'private' && (! filled($profile->headline) || ! filled($profile->intro))) {
                throw ValidationException::withMessages(['visibility' => 'Save a headline and an introduction before sharing your profile.']);
            }
            if ($profile->visibility === 'private') {
                PortfolioProject::unlinkApplications(PortfolioProject::where('user_id', $profile->user_id));
                ProfessionalReferenceShare::whereIn('contact_request_id', $profile->contactRequests()->select('id'))->delete();
            }
            $profile->discoverable = $profile->visibility !== 'private' && $request->boolean('discoverable');
            $profile->accepts_contact = $profile->visibility !== 'private' && $request->boolean('accepts_contact');
            if (! $profile->accepts_contact || ! $profile->discoverable) {
                $profile->jobInvitations()->where('status', 'pending')->update(['status' => 'closed', 'responded_at' => now()]);
            }
            if (! $profile->accepts_contact) {
                $profile->contactRequests()->where('status', 'pending')->update(['status' => 'closed', 'responded_at' => now()]);
            }
            $profile->indexable = $profile->visibility === 'public' && $request->boolean('indexable');
            $profile->revision++;
            $profile->saveOrFail();
        });

        return to_route($request->routeIs('candidate.privacy.visibility') ? 'candidate.privacy.index' : 'candidate.profile.edit')
            ->with('notice', 'Profile visibility updated.');
    }

    private function checkRevision(CandidateProfile $profile, int $revision): void
    {
        if (($profile->exists ? $profile->revision : 0) !== $revision) {
            throw ValidationException::withMessages(['revision' => 'This profile changed in another tab. Reload before saving.']);
        }
    }

    public function preview(Request $request): View
    {
        $profile = $this->own($request);
        $audience = $request->query('audience');
        abort_unless(in_array($audience, [null, 'visitor', 'employer'], true), 404);
        if ($audience !== null) {
            $visible = $audience === 'visitor' ? CandidateProfile::visibleTo(null) : CandidateProfile::shared();
            if (! $visible->whereKey($profile->id)->exists()) {
                return view('candidate.profile.unavailable', compact('audience'));
            }
        }

        return view('candidate.profile.show', $this->content($profile, $audience !== 'visitor') + ['preview' => true, 'audience' => $audience]);
    }

    private function content(CandidateProfile $profile, bool $employer): array
    {
        $certifications = $profile->certifications()->forDisplay($employer)->get();
        $projects = PortfolioProject::onProfile($profile, $employer)->latest('id')->get();
        $endorsements = SkillEndorsement::showcase($profile, $employer);

        return compact('profile', 'certifications', 'projects', 'endorsements');
    }

    public function show(Request $request, string $handle): Response
    {
        $profile = CandidateProfile::readableBy($request->user())->withBookmark($request->user())->where('handle', $handle)->firstOrFail();

        $content = $this->content($profile, CandidateProfile::approvedEmployer($request->user()));
        $response = response()->view('candidate.profile.show', $content + ['preview' => false, 'audience' => null]);
        if (! $profile->canIndex()) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    public function photo(Request $request, ?string $handle = null): StreamedResponse
    {
        $profile = $handle === null ? $this->own($request) : CandidateProfile::readableBy($request->user())->where('handle', $handle)->firstOrFail();
        abort_unless($profile->photo && Storage::disk('local')->exists($profile->photo), 404);

        return Storage::disk('local')->response($profile->photo, 'photo.jpg', [
            'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
