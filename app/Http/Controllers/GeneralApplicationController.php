<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\CandidateResume;
use App\Models\Department;
use App\Models\Employer;
use App\Models\GeneralApplication;
use App\Models\TalentPoolEntry;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Services\ResumeDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class GeneralApplicationController
{
    public function create(Request $request, string $slug): View|RedirectResponse
    {
        $user = $request->user();
        $company = GeneralApplication::accepting($user)->where('profile_slug', $slug)->firstOrFail();
        $existing = $this->existing($user, $company);
        if ($existing) {
            return to_route('candidate.general.show', $existing);
        }

        return view('general.create', [
            'company' => $company,
            'departments' => Department::where('is_active', true)->orderBy('sort_order')->get(),
            'resumes' => $user->can('profile.own.view') ? $user->resumes()->orderByDesc('is_default')->get() : collect(),
        ]);
    }

    private function existing(User $user, Employer $company): ?GeneralApplication
    {
        return GeneralApplication::where('user_id', $user->id)->where('employer_id', $company->id)
            ->whereNull('closed_at')->first();
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $data = $request->validate([
            'recipient' => ['required', 'string', 'size:64'],
            'department' => ['required', 'string', 'max:100'],
            'positions' => ['required', 'string', 'max:180'],
            'location' => ['required', 'string', 'max:120'],
            'introduction' => ['required', 'string', 'max:2000'],
            'resume' => ['nullable', 'string', 'size:64'],
            'consent' => ['accepted'], 'community' => ['sometimes', 'boolean'],
        ]);

        return DB::transaction(function () use ($request, $data, $slug) {
            $user = $request->user();
            $company = GeneralApplication::accepting($user)->where('profile_slug', $slug)->lockForUpdate()->firstOrFail();
            if (! hash_equals(GeneralApplication::recipient($company, $user), $data['recipient'])) {
                throw ValidationException::withMessages(['recipient' => 'Account or company details changed. Review your application again.']);
            }
            if ($existing = $this->existing($user, $company)) {
                return to_route('candidate.general.show', $existing)->with('notice', 'You already applied to this company.');
            }
            $department = Department::where('is_active', true)->where('slug', $data['department'])->first();
            if (! $department) {
                throw ValidationException::withMessages(['department' => 'Choose an available department.']);
            }

            $applicant = $user->only('name', 'email') + $request->only('positions', 'location', 'introduction');
            if (isset($data['resume'])) {
                Gate::authorize('profile.own.view');
                User::lockForUpdate()->findOrFail($user->id);
                $resume = $user->resumes()->lockForUpdate()->get()->first(
                    fn (CandidateResume $file) => hash_equals($file->selectionKey(), $data['resume'])
                );
                if (! $resume || ! Storage::disk('local')->exists($resume->path)) {
                    throw ValidationException::withMessages(['resume' => 'This resume changed or is unavailable. Choose a resume again.']);
                }
                $applicant['resume'] = ['id' => $resume->id, 'key' => $resume->selectionKey(), 'filename' => $resume->filename];
            }

            $entry = new GeneralApplication;
            $entry->employer_id = $company->id;
            $entry->owner_id = $company->user_id;
            $entry->user_id = $user->id;
            $entry->company_name = $company->name;
            $entry->department = $department->name;
            $entry->applicant = $applicant;
            $entry->consented_at = now();
            $entry->community_at = $request->boolean('community') ? now() : null;
            $entry->save();
            NoticeCenter::send($company->user, NoticeTopic::ApplicantActivity, 'New general application',
                'Open your general applications to review a new submission.', 'employer.general.show', ['id' => $entry->id],
                'general:'.$entry->id, ['general' => $entry->id]);

            return to_route('candidate.general.show', $entry)->with('notice', 'General application sent.');
        });
    }

    public function history(Request $request): View
    {
        return view('general.index', ['employer' => false,
            'entries' => GeneralApplication::where('user_id', $request->user()->id)->latest('id')->paginate(12)]);
    }

    public function inbox(Request $request): View
    {
        $filters = $request->validate([
            'company' => 'nullable|integer|min:1', 'status' => 'nullable|in:new,reviewed,community',
            'department' => 'nullable|string|max:100',
        ]);
        $owner = $request->user();
        $query = GeneralApplication::receivedBy($owner);
        $departments = (clone $query)->distinct()->orderBy('department')->pluck('department');
        $entries = $query->when($filters['company'] ?? null, fn ($q, $id) => $q->where('employer_id', $id))
            ->when($filters['department'] ?? null, fn ($q, $name) => $q->where('department', $name))
            ->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
                'new' => $q->whereNull('reviewed_at'), 'reviewed' => $q->whereNotNull('reviewed_at'), 'community' => $q->community(),
            })->latest('id')->paginate(12)->appends($filters);

        return view('general.index', compact('entries', 'filters', 'departments') + [
            'employer' => true, 'companies' => Employer::where('user_id', $owner->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function receipt(Request $request, int $id): View
    {
        return view('general.show', ['employer' => false,
            'entry' => GeneralApplication::where('user_id', $request->user()->id)->findOrFail($id)]);
    }

    public function show(Request $request, int $id): View
    {
        return view('general.show', ['employer' => true, 'entry' => GeneralApplication::receivedBy($request->user())->findOrFail($id)]);
    }

    public function resume(Request $request, int $id): Response
    {
        $entry = GeneralApplication::receivedBy($request->user())->findOrFail($id);
        $resume = $entry->sharedResume() ?? abort(404);

        return ResumeDocument::serve($resume->only('filename', 'format', 'path', 'preview_text'), $request->boolean('preview'));
    }

    public function withdraw(Request $request, int $id): RedirectResponse
    {
        $request->validate(['action' => 'required|in:leave,withdraw']);

        return DB::transaction(function () use ($request, $id) {
            $entry = GeneralApplication::where('user_id', $request->user()->id)->whereNull('closed_at')->lockForUpdate()->findOrFail($id);
            $leave = $request->input('action') === 'leave';
            abort_if($leave && ! $entry->isMember(), 409);
            $notify = GeneralApplication::receivedBy($entry->owner)->whereKey($entry)->exists();
            $this->removeAccess($entry, $leave, true);
            if ($notify) {
                $event = $leave ? 'left' : 'withdrawn';
                NoticeCenter::send($entry->owner, NoticeTopic::ApplicantActivity,
                    $leave ? 'Talent community membership ended' : 'General application withdrawn',
                    'General application #'.$entry->id.($leave ? ' · Contact only about this application.' : ' · Stop outreach and discard downloaded copies.'),
                    $leave ? 'employer.general.show' : 'employer.general.index', $leave ? ['id' => $entry->id] : [],
                    'general:'.$entry->id.':'.$event, ['general' => $entry->id, 'event' => $event]);
            }

            return to_route('candidate.general.show', $entry)->with('notice', $leave ? 'You left the talent community.' : 'General application withdrawn.');
        });
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $request->validate(['action' => 'required|in:review,close']);

        return DB::transaction(function () use ($request, $id) {
            $entry = GeneralApplication::receivedBy($request->user())->lockForUpdate()->findOrFail($id);
            $close = $request->input('action') === 'close';
            if ($close) {
                $this->removeAccess($entry, false, false);
            } else {
                $entry->reviewed_at ??= now();
                $entry->save();
            }
            $event = $close ? 'closed' : 'reviewed';
            NoticeCenter::send($entry->candidate, NoticeTopic::ApplicationUpdates, 'General application '.$event,
                'Open your general applications to see the latest status.', 'candidate.general.show', ['id' => $entry->id],
                'general:'.$entry->id.':'.$event, ['general' => $entry->id, 'event' => $event]);

            return to_route($close ? 'employer.general.index' : 'employer.general.show', $close ? [] : [$entry->id])
                ->with('notice', $close ? 'Application closed.' : 'Application marked reviewed.');
        });
    }

    private function removeAccess(GeneralApplication $entry, bool $leaveOnly, bool $candidate): void
    {
        if ($entry->isMember()) {
            $entry->left_at = now();
        }
        if (! $leaveOnly) {
            $entry->withdrawn = $candidate;
            $entry->closed_at = now();
            $entry->applicant = null;
        }
        $entry->save();
        TalentPoolEntry::where('general_application_id', $entry->id)->delete();
    }
}
