<?php

namespace App\Http\Controllers;

use App\Models\CoverLetter;
use App\Models\JobListing;
use App\Models\User;
use App\Services\ResumeMatch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CoverLetterController
{
    public function index(Request $request): View
    {
        return view('candidate.cover-letters', [
            'letters' => $request->user()->coverLetters()->latest('updated_at')->latest('id')->get(),
        ]);
    }

    public function edit(Request $request, ResumeMatch $matcher, ?int $id = null): View
    {
        $user = $request->user();
        $draft = $id ? $user->coverLetters()->findOrFail($id) : null;
        $copy = $request->query('copy');
        if ($copy !== null) {
            abort_unless(! $draft && is_string($copy) && ctype_digit($copy), 404);
            $copy = $user->coverLetters()->findOrFail($copy);
        }

        $target = $draft ? $draft->target : $request->query('job');
        $job = null;
        if ($target !== null) {
            abort_unless(is_string($target), 404);
            if (! $draft) {
                abort_unless($user->can('jobs.view'), 403);
                $job = $matcher->listing($target);
            } elseif ($user->can('jobs.view')) {
                // The private draft remains editable even after a posting closes.
                $job = $matcher->findListing($target);
            }
        }
        $company = $job instanceof JobListing ? ($job->is_confidential ? '' : $job->publicCompanyName()) : $job?->company_name;
        $content = $draft?->content ?? $copy?->content ?? ['name' => $user->name, 'email' => $user->email];
        if ($job && ! $draft) {
            $content['title'] = $job->title;
            $content['company'] = $company;
        }
        $label = $copy ? 'Copy of '.$copy->label : ($job ? implode(' · ', array_filter([$job->title, $company])) : 'My cover letter');
        $config = [
            'label' => $draft?->label ?? Str::limit($label, 100, ''),
            'content' => $content,
            'revision' => $draft?->revision,
            'target' => $target,
            'saveUrl' => route('candidate.letters.save', ['id' => $draft?->id]),
            'id' => $draft?->id,
        ];

        return view('candidate.cover-letter-builder', compact('config', 'job', 'copy'));
    }

    // Load titles on demand so a letter saved in a second tab is available without reloading Quick Apply.
    public function library(Request $request): JsonResponse
    {
        return response()->json($request->user()->coverLetters()->latest('updated_at')->latest('id')
            ->get(['id', 'label'])->map(fn ($letter) => [
                'id' => $letter->id, 'label' => $letter->label, 'url' => route('candidate.letters.content', $letter),
            ]));
    }

    public function content(Request $request, int $id): JsonResponse
    {
        $letter = $request->user()->coverLetters()->findOrFail($id);

        return response()->json(['content' => $letter->content, 'target' => $letter->target]);
    }

    public function save(Request $request, ResumeMatch $matcher, ?int $id = null): JsonResponse
    {
        // JSON validation failures never flash draft content back into the session.
        abort_unless($request->isJson() && $request->expectsJson(), 415);
        $data = $request->validate([
            'revision' => $id === null ? 'present|prohibited' : 'required|uuid',
            'label' => 'required|string|max:100',
            'target' => 'nullable|string|max:30',
            'content' => 'required|array:template,name,email,title,company,recipient,opening,body,closing,signoff',
            'content.template' => 'nullable|string|in:technician,advisor,sales,parts,collision,apprentice',
            'content.name' => 'nullable|string|max:255',
            'content.email' => 'nullable|string|email|max:255',
            'content.title' => 'nullable|string|max:255',
            'content.company' => 'nullable|string|max:255',
            'content.recipient' => 'nullable|string|max:150',
            'content.opening' => 'nullable|string|max:1500',
            'content.body' => 'nullable|string|max:4000',
            'content.closing' => 'nullable|string|max:1000',
            'content.signoff' => 'nullable|string|max:80',
        ]);

        if ($id === null && isset($data['target'])) {
            abort_unless($request->user()->can('jobs.view'), 403);
            $matcher->listing($data['target']);
        }

        return DB::transaction(function () use ($request, $data, $id) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            if ($id !== null) {
                $letter = $owner->coverLetters()->lockForUpdate()->findOrFail($id);
                if ($letter->revision !== $data['revision']) {
                    return response()->json(['message' => 'This draft changed in another tab. Copy your edits before reloading.'], 409);
                }
            } else {
                if ($owner->coverLetters()->count() >= CoverLetter::LIMIT) {
                    return response()->json(['message' => 'Delete an unused cover letter before saving another draft.'], 422);
                }
                $letter = $owner->coverLetters()->make();
                $letter->target = $data['target'] ?? null;
            }
            $letter->label = $data['label'];
            $letter->content = $data['content'];
            $letter->revision = (string) Str::uuid();
            $letter->save();

            return response()->json([
                'id' => $letter->id,
                'revision' => $letter->revision,
                'saveUrl' => route('candidate.letters.save', $letter),
                'url' => route('candidate.letters.edit', $letter),
            ]);
        });
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $request->validate(['revision' => 'required|uuid']);
        $deleted = $request->user()->coverLetters()->whereKey($id)->where('revision', $request->input('revision'))->delete();
        if (! $deleted) {
            return to_route('candidate.letters.index')->withErrors(['revision' => 'This draft changed or was deleted. Review the latest version.']);
        }

        return to_route('candidate.letters.index')->with('notice', 'Cover letter deleted.');
    }
}
