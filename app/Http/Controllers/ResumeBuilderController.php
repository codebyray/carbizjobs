<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\InterviewAnswer;
use App\Models\ResumeDraft;
use App\Models\SkillEndorsement;
use App\Models\User;
use App\Services\ResumeMatch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ResumeBuilderController
{
    public function edit(Request $request, ResumeMatch $matcher): View
    {
        $owner = $request->user();
        $version = $request->query('version');
        abort_unless($version === null || $version === 'new' || (is_string($version) && ctype_digit($version)), 404);
        $draft = match ($version) {
            'new' => null,
            null => $owner->resumeDrafts()->latest('updated_at')->latest('id')->first(),
            default => $owner->resumeDrafts()->findOrFail($version),
        };
        $file = $draft ? $owner->resumes()->where('resume_draft_id', $draft->id)->first() : null;

        $jobKey = $request->query('job');
        $job = null;
        $suggestions = [];
        if ($jobKey !== null) {
            abort_unless($draft && is_string($jobKey) && $owner->can('jobs.view'), 404);
            $job = $matcher->listing($jobKey);
            foreach ($matcher->analyze($owner, $job, $draft)['ideas'] as $idea) {
                $suggestions[$idea['field']][] = $idea['value'];
            }
        }

        return view('candidate.resume-builder', [
            'jobKey' => $jobKey,
            'job' => $job,
            'suggestions' => $suggestions,
            'draft' => $draft,
            'file' => $file,
            'fileCount' => $owner->resumes()->count(),
            'versionCount' => $owner->resumeDrafts()->count(),
        ]);
    }

    public function sources(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = CandidateProfile::where('user_id', $user->id)->first();
        $accomplishments = [];
        if ($user->can('use-interviews')) {
            $accomplishments = InterviewAnswer::ownedBy($user)->where('kind', 'accomplishment')
                ->latest('updated_at')->get(['title', 'details'])->map(function ($answer) {
                    $details = $answer->details;

                    return ['title' => $answer->title, 'description' => implode("\n", array_filter([
                        $details['action'] ?? null, $details['result'] ?? null,
                    ], 'filled'))];
                });
        }

        return response()->json([
            'name' => $profile?->display_name ?: $user->name,
            'email' => $user->email,
            'headline' => $profile?->headline,
            'location' => implode(', ', array_filter([$profile?->city, $profile?->state_code])),
            'website' => $profile?->website,
            'summary' => $profile?->intro,
            'skills' => $profile ? array_values(SkillEndorsement::skills($profile)) : [],
            'certifications' => $user->certifications()->current()->get(['name', 'kind'])->map->label(),
            'experience' => collect($profile?->experience)->map(fn ($job) => Arr::only($job, ['title', 'company', 'period', 'description']))->values(),
            'education' => $profile?->training || $profile?->school_name
                ? [['company' => $profile->school_name, 'description' => $profile->training]] : [],
            'accomplishments' => $accomplishments,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        // Keep private fields out of flashed form input on validation errors.
        abort_unless($request->isJson() && $request->expectsJson(), 415);
        $rules = [
            'revision' => 'present|nullable|uuid',
            'create' => 'sometimes|boolean',
            'label' => 'sometimes|required|string|max:80',
            'content.order' => ['sometimes', 'list', 'size:'.count(ResumeDraft::SECTIONS)],
            'content.order.*' => ['string', 'distinct', Rule::in(ResumeDraft::SECTIONS)],
            'content.hidden' => ['sometimes', 'list', 'max:'.count(ResumeDraft::SECTIONS)],
            'content.hidden.*' => ['string', 'distinct', Rule::in(ResumeDraft::SECTIONS)],
            'content' => 'required|array:order,hidden,template,name,email,phone,location,website,headline,summary,skills,certifications,experience,education,accomplishments',
            'content.template' => ['required', Rule::in(array_keys(ResumeDraft::TEMPLATES))],
            'content.name' => 'nullable|string|max:255',
            'content.email' => 'nullable|string|email|max:255',
            'content.phone' => 'nullable|string|max:40',
            'content.location' => 'nullable|string|max:120',
            'content.website' => 'nullable|string|max:500',
            'content.headline' => 'nullable|string|max:120',
            'content.summary' => 'nullable|string|max:2000',
            'content.skills' => 'nullable|string|max:4000',
            'content.certifications' => 'nullable|string|max:6000',
        ];
        foreach (['experience', 'education', 'accomplishments'] as $section) {
            $rules["content.$section"] = 'present|list|max:'.ResumeDraft::LIMIT;
            $rules["content.$section.*"] = $section === 'accomplishments' ? 'array:title,description' : 'array:title,company,period,description';
            $rules["content.$section.*.title"] = 'nullable|string|max:150';
            $rules["content.$section.*.company"] = 'nullable|string|max:255';
            $rules["content.$section.*.period"] = 'nullable|string|max:60';
            $rules["content.$section.*.description"] = 'nullable|string|max:2000';
        }
        $data = $request->validate($rules);

        return DB::transaction(function () use ($request, $data) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            if ($data['revision'] !== null) {
                $draft = $owner->resumeDrafts()->where('revision', $data['revision'])->lockForUpdate()->first();
                if (! $draft) {
                    return response()->json(['message' => 'This draft changed in another tab. Download your edits before reloading.'], 409);
                }
            } else {
                if (empty($data['create']) && $owner->resumeDrafts()->exists()) {
                    return response()->json(['message' => 'A draft was already created. Reload before saving.'], 409);
                }
                $draft = $this->newVersion($owner);
            }

            $draft->label = $data['label'] ?? $draft->versionName();
            $draft->content = $data['content'];
            $draft->revision = (string) Str::uuid();
            $draft->save();

            return response()->json(['revision' => $draft->revision, 'url' => route('candidate.resumes.builder', ['version' => $draft->id])]);
        });
    }

    // Called under the owner lock shared by draft saves and library changes.
    private function newVersion(User $owner): ResumeDraft
    {
        if ($owner->resumeDrafts()->count() >= ResumeDraft::VERSIONS) {
            throw ValidationException::withMessages(['label' => 'Delete an unused draft before creating another version.']);
        }

        return $owner->resumeDrafts()->make();
    }

    public function duplicate(Request $request): RedirectResponse
    {
        $request->validate(['revision' => 'required|uuid']);
        $copy = DB::transaction(function () use ($request) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $source = $owner->resumeDrafts()->where('revision', $request->input('revision'))->lockForUpdate()->first();
            if (! $source) {
                throw ValidationException::withMessages(['revision' => 'This version changed. Reload before duplicating.']);
            }
            $copy = $this->newVersion($owner);
            $copy->label = Str::limit('Copy of '.$source->versionName(), 80, '');
            $copy->content = $source->content;
            $copy->revision = (string) Str::uuid();
            $copy->save();

            return $copy;
        });

        return to_route('candidate.resumes.builder', ['version' => $copy->id])->with('notice', 'Version duplicated. Give the copy a name for your target role.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['revision' => 'required|uuid']);
        $deleted = ResumeDraft::where('user_id', $request->user()->id)->where('revision', $request->input('revision'))->delete();
        if (! $deleted) {
            return to_route('candidate.resumes.builder')->withErrors(['revision' => 'This draft changed. Review it before deleting.']);
        }

        return to_route('candidate.resumes.index')->with('notice', 'Resume draft deleted.');
    }
}
