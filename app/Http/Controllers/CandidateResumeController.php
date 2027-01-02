<?php

namespace App\Http\Controllers;

use App\Models\CandidateResume;
use App\Models\User;
use App\Services\ResumeDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CandidateResumeController
{
    public function index(Request $request): View
    {
        return view('candidate.resumes', [
            'versions' => $request->user()->resumeDrafts()->latest('updated_at')->latest('id')
                ->get(['id', 'label', 'revision', 'updated_at']),
            'resumes' => $request->user()->resumes()
                ->orderByDesc('is_default')->latest('uploaded_at')->latest('id')
                ->get(['id', 'label', 'filename', 'format', 'size', 'uploaded_at', 'is_default', 'resume_draft_id', 'draft_revision']),
        ]);
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $owner = $request->user();
        if ($id !== null) {
            $owner->resumes()->findOrFail($id);
        }

        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'file' => [$id !== null ? 'nullable' : 'required', 'file', 'extensions:pdf,doc,docx', 'max:'.(CandidateResume::MAX_MB * 1024)],
            'default' => ['sometimes', 'boolean'],
        ]);
        $this->storeDocument($owner, $data, $id);

        return to_route('candidate.resumes.index')->with('notice', $id !== null ? 'Resume updated.' : 'Resume uploaded.');
    }

    public function publish(Request $request): JsonResponse
    {
        abort_unless($request->expectsJson(), 415);
        $data = $request->validate([
            'revision' => 'required|uuid',
            'selection' => 'present|nullable|string|size:64',
            'file' => ['required', 'file', 'extensions:pdf', 'max:'.(CandidateResume::MAX_MB * 1024)],
            'default' => 'sometimes|boolean',
        ]);
        $this->storeDocument($request->user(), $data, null);

        return response()->json(['url' => route('candidate.resumes.index')]);
    }

    private function storeDocument(User $owner, array $data, ?int $id): void
    {
        $file = $data['file'] ?? null;
        $document = $file ? ResumeDocument::inspect($file) : null;
        $path = $file ? 'resumes/'.$owner->id.'/'.Str::uuid().'.bin' : null;

        try {
            $previous = DB::transaction(function () use ($owner, $data, $id, $file, $document, $path) {
                // Serialize uploads and default changes even when the library is empty.
                User::lockForUpdate()->findOrFail($owner->id);
                $draft = null;
                if (isset($data['revision'])) {
                    $draft = $owner->resumeDrafts()->where('revision', $data['revision'])->lockForUpdate()->first();
                    if (! $draft) {
                        throw ValidationException::withMessages(['revision' => 'This draft changed. Reload before saving the PDF.']);
                    }
                    $resume = $owner->resumes()->where('resume_draft_id', $draft->id)->first();
                    if ($resume?->selectionKey() !== $data['selection']) {
                        throw ValidationException::withMessages(['selection' => 'The library file changed. Reload before saving the PDF.']);
                    }
                } else {
                    $resume = $id !== null ? $owner->resumes()->findOrFail($id) : null;
                }
                $count = $owner->resumes()->count();
                if (! $resume && $count >= CandidateResume::LIMIT) {
                    throw ValidationException::withMessages(['file' => 'Your resume library is full. Replace or delete a resume first.']);
                }
                $resume ??= $owner->resumes()->make();
                $previous = $file ? $resume->path : null;
                if ($file) {
                    if (! Storage::disk('local')->put($path, Crypt::encryptString($file->get()), 'private')) {
                        throw ValidationException::withMessages(['file' => 'Could not save this resume. Please try again.']);
                    }
                    $resume->forceFill($document);
                    $resume->path = $path;
                    // A manual file replacement ends the association with a builder version.
                    $resume->resume_draft_id = $draft?->id;
                    $resume->draft_revision = $draft?->revision;
                }
                $resume->label = $draft?->versionName() ?? $data['label'];
                if (! $count || (! $resume->is_default && ! empty($data['default']))) {
                    $owner->resumes()->where('is_default', true)->update(['is_default' => null]);
                    $resume->is_default = true;
                }
                $resume->save();

                return $previous;
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
        if ($previous) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($previous));
        }
    }

    public function makeDefault(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $resume = $owner->resumes()->findOrFail($id);
            if (! $resume->is_default) {
                $owner->resumes()->where('is_default', true)->update(['is_default' => null]);
                $resume->is_default = true;
                $resume->save();
            }
        });

        return to_route('candidate.resumes.index')->with('notice', 'Default resume updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $resume = $owner->resumes()->findOrFail($id);
            $resume->delete();
            if ($resume->is_default) {
                $next = $owner->resumes()->latest('uploaded_at')->latest('id')->first();
                if ($next) {
                    $next->is_default = true;
                    $next->save();
                }
            }
            DB::afterCommit(fn () => Storage::disk('local')->delete($resume->path));
        });

        return to_route('candidate.resumes.index')->with('notice', 'Resume deleted.');
    }

    public function file(Request $request, int $id): Response
    {
        $resume = $request->user()->resumes()->findOrFail($id);

        return ResumeDocument::serve($resume->only('path', 'format', 'filename', 'preview_text'), $request->boolean('preview'));
    }
}
