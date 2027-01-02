<?php

namespace App\Http\Controllers;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Services\ResumeMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ResumeMatchController
{
    public function __invoke(Request $request, ResumeMatch $matcher): Response
    {
        $user = $request->user();
        $key = $request->query('job');
        abort_unless($key === null || is_string($key), 404);
        $job = $key === null ? null : $matcher->listing($key);

        $versions = $user->resumeDrafts()->latest('updated_at')->latest('id')->get(['id', 'label']);
        $files = $user->resumes()->orderByDesc('is_default')->latest('uploaded_at')
            ->get(['id', 'label', 'format', 'is_default']);

        $choice = $request->query('resume') ?? ($versions->isNotEmpty() ? 'version-'.$versions->first()->id
            : ($files->isNotEmpty() ? 'file-'.$files->first()->id : 'text'));
        $draft = $file = null;
        if ($choice !== 'text') {
            abort_unless(is_string($choice) && preg_match('/^(version|file)-([1-9][0-9]{0,17})$/D', $choice, $parts), 404);
            if ($parts[1] === 'version') {
                $draft = $user->resumeDrafts()->findOrFail($parts[2]);
            } else {
                $file = $user->resumes()->findOrFail($parts[2]);
                // A linked version is a proxy only while it still describes the saved PDF.
                if ($file->resume_draft_id) {
                    $draft = $user->resumeDrafts()->where('revision', $file->draft_revision)->find($file->resume_draft_id);
                }
            }
        }
        $context = compact('versions', 'files', 'choice', 'draft', 'file', 'key', 'job');
        if (! $job) {
            abort_unless($request->isMethod('get'), 404);

            return response()->view('candidate.resume-match', $context + $this->openings($request));
        }

        $text = $file?->preview_text;
        $error = null;
        if ($request->isMethod('post')) {
            abort_if($draft || filled($text), 422);
            // Read pasted text from the body only. Never flash or redirect private resume text.
            $text = $request->post()['text'] ?? null;
            if (! is_string($text) || blank($text) || mb_strlen($text) > 50000) {
                $text = null;
                $error = 'Paste between 1 and 50,000 characters of resume text.';
            }
        }
        $report = $draft || filled($text) ? $matcher->analyze($user, $job, $draft ?? $text) : null;

        return response()->view('candidate.resume-match', $context + compact('report', 'error'), $error ? 422 : 200);
    }

    private function openings(Request $request): array
    {
        $kind = $request->query('kind') === 'partner' ? 'partner' : 'direct';
        $q = $request->query('q') ?? '';
        abort_unless(is_string($q) && mb_strlen($q) <= 100, 422);
        $saved = $request->boolean('saved') && $request->user()->can('jobs.saved.view');
        $query = $kind === 'direct' ? JobListing::visible()->with('employer:id,name') : ExternalJob::visible();
        $jobs = $query->forHiring()
            ->when($saved, fn ($jobs) => $jobs->whereHas('saves', fn ($saves) => $saves->where('user_id', $request->user()->id)))
            ->when(filled($q), function ($jobs) use ($kind, $q) {
                $term = '%'.addcslashes(trim($q), '%_\\').'%';
                $jobs->where(function ($search) use ($kind, $term) {
                    $search->whereLike('title', $term)->orWhereLike('city', $term);
                    if ($kind === 'direct') {
                        $search->orWhere(fn ($direct) => $direct->where('is_confidential', false)
                            ->whereHas('employer', fn ($company) => $company->whereLike('name', $term)));
                    } else {
                        $search->orWhereLike('company_name', $term);
                    }
                });
            })
            ->latest('published_at')->latest('id')->simplePaginate(10)
            ->appends($request->only('resume', 'q', 'kind', 'saved'));

        return compact('jobs', 'kind', 'q', 'saved');
    }
}
