<?php

namespace App\Http\Controllers;

use App\Models\CandidateResume;
use App\Models\User;
use App\Services\ResumeDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Throwable;

final class CandidateResumeController
{
    public function index(Request $request): View
    {
        return view('candidate.resumes', [
            'resumes' => $request->user()->resumes()
                ->orderByDesc('is_default')->latest('uploaded_at')->latest('id')
                ->get(['id', 'label', 'filename', 'format', 'size', 'uploaded_at', 'is_default']),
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
        $file = $data['file'] ?? null;
        $document = $file ? ResumeDocument::inspect($file) : null;
        $path = $file ? 'resumes/'.$owner->id.'/'.Str::uuid().'.bin' : null;

        try {
            $previous = DB::transaction(function () use ($owner, $data, $id, $file, $document, $path) {
                // Serialize uploads and default changes even when the library is empty.
                User::lockForUpdate()->findOrFail($owner->id);
                $count = $owner->resumes()->count();
                if ($id === null && $count >= CandidateResume::LIMIT) {
                    throw ValidationException::withMessages(['file' => 'Your resume library is full. Replace or delete a resume first.']);
                }
                $resume = $id !== null ? $owner->resumes()->findOrFail($id) : $owner->resumes()->make();
                $previous = $file ? $resume->path : null;
                if ($file) {
                    if (! Storage::disk('local')->put($path, Crypt::encryptString($file->get()), 'private')) {
                        throw ValidationException::withMessages(['file' => 'Could not save this resume. Please try again.']);
                    }
                    $resume->forceFill($document);
                    $resume->path = $path;
                }
                $resume->label = $data['label'];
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

        return to_route('candidate.resumes.index')->with('notice', $id !== null ? 'Resume updated.' : 'Resume uploaded.');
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
        $disk = Storage::disk('local');
        abort_unless($disk->exists($resume->path), 404);

        $preview = $request->boolean('preview');
        $pdf = $preview && $resume->format === 'pdf';
        if ($preview && ! $pdf) {
            return response($resume->preview_text ?: 'A text preview is unavailable for this Word file. Download the original to view it.', 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Security-Policy' => "sandbox; default-src 'none'; frame-ancestors 'self'",
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $encrypted = $disk->get($resume->path);
        abort_if($encrypted === null, 404);

        return response(Crypt::decryptString($encrypted), 200, [
            'Content-Type' => $pdf ? 'application/pdf' : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($pdf ? 'inline' : 'attachment', $resume->filename, str_replace(['%', '/', '\\'], '_', Str::ascii($resume->filename))),
            'Content-Security-Policy' => $pdf
                ? "default-src 'none'; object-src 'self'; frame-ancestors 'self'"
                : "sandbox; default-src 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
