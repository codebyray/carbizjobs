<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Events\PortalChanged;
use App\Models\ExternalJob;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Services\ApplicationWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ApplicationController
{
    public function board(Request $request, ApplicationWorkspace $workspace): View
    {
        return view('candidate.workspace.index', $workspace->board($request->user(), $this->filters($request)));
    }

    private function filters(Request $request): array
    {
        return array_filter(validator($request->query(), [
            'q' => 'nullable|string|max:100',
            'priority' => ['nullable', Rule::in(array_keys(JobApplication::PRIORITIES))],
            'source' => ['nullable', Rule::in(array_keys(ApplicationWorkspace::SOURCES))],
            'due' => 'nullable|boolean',
            'view' => 'nullable|in:closed',
            'limit' => 'sometimes|integer|min:12|max:100000',
        ])->validate(), fn ($value) => filled($value));
    }

    public function editor(Request $request, ApplicationWorkspace $workspace, string $source = 'new', int $id = 0): View
    {
        $user = $request->user();
        [$entry, $receipt] = $source === 'new' ? [null, null] : $workspace->resolve($user, $source, $id);
        if (! $entry) {
            Gate::authorize('applications.own.create');
        }

        $card = $source === 'new' ? null : $workspace->details($user, $entry, $receipt);

        return view('candidate.workspace.editor', compact('entry', 'card', 'source', 'id'));
    }

    public function saveCard(Request $request, ApplicationWorkspace $workspace, string $source = 'new', int $id = 0): JsonResponse
    {
        $user = $request->user();
        $filters = $this->filters($request);
        [$stage, $key] = DB::transaction(function () use ($workspace, $user, $source, $id, $request) {
            [$entry, $receipt] = $source === 'new' ? [null, null] : $workspace->resolve($user, $source, $id, true);
            if ($source !== 'new') {
                $request->validate(['revision' => 'required|string|size:64']);
                abort_unless(hash_equals($workspace->revision($entry, $receipt), $request->input('revision')), 409,
                    'This card changed. Refresh the board and try again.');
            }

            if (! $entry) {
                Gate::authorize('applications.own.create');
                $entry = $user->applications()->make();
            }
            if ($receipt) {
                $entry->application_submission_id = $receipt->id;
                $entry->job_listing_id = $receipt->job_listing_id;
                $entry->applied_on ??= $receipt->created_at->setTimezone(JobApplication::TIMEZONE)->toDateString();
            }

            $values = $this->values($request, $entry, $source === 'new');
            $entry->fill($values);
            $entry->saved_job_id = null;
            if ($entry->isDirty('follow_up_on')) {
                $entry->reminded_at = null;
            }
            $entry->saveOrFail();
            PortalChanged::notify($user);

            return [$entry->status, $receipt ? 'submission-'.$receipt->id : 'tracker-'.$entry->id];
        }, 3);

        $board = $workspace->board($user, $filters);

        return response()->json([
            'message' => $source === 'new' ? 'Added to your private workspace.' : 'Private tracker updated · '.$stage->label(),
            'key' => $key,
            'html' => view('candidate.workspace.board', $board)->render(),
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $filter = is_string($request->query('status')) ? ApplicationStatus::tryFrom($request->query('status'))?->value : null;
        $filter ??= 'active';
        $reminders = $request->boolean('reminders') && ! in_array($filter, ['archived', 'rejected'], true);
        $today = now(JobApplication::TIMEZONE)->toDateString();
        $counts = $user->applications()->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $active = $counts->except(['rejected', 'archived'])->sum();
        $query = $user->applications()->withListing();
        if ($filter === 'active') {
            $query->active();
        } else {
            $query->where('status', $filter);
        }
        if ($reminders) {
            $query->whereNotNull('follow_up_on');
        }
        $applications = $query->orderByRaw('case when follow_up_on is null then 1 else 0 end')
            ->orderBy('follow_up_on')->latest('updated_at')->latest('id')
            ->paginate(12)->appends(['status' => $filter, 'reminders' => $reminders ?: null]);

        return view('candidate.applications', compact('applications', 'filter', 'counts', 'active', 'reminders', 'today'));
    }

    public function track(Request $request, string $kind, int $id): View|RedirectResponse
    {
        $job = $this->visibleJob($kind, $id);
        $existing = $request->user()->applications()->where(JobApplication::target($job))->first();
        if ($existing) {
            return to_route('candidate.applications.edit', $existing);
        }

        Gate::authorize('applications.own.create');

        $application = new JobApplication;
        if ($job instanceof ExternalJob && $job->isSample() && ! $job->previewOnly() && $request->boolean('simulate')) {
            $application->status = ApplicationStatus::Applied;
        }

        return view('candidate.application', compact('application', 'job', 'kind'));
    }

    public function store(Request $request, string $kind, int $id): RedirectResponse
    {
        $job = $this->visibleJob($kind, $id);
        $values = $this->values($request, new JobApplication);
        $application = $request->user()->applications()->firstOrCreate(JobApplication::target($job), $values);

        if (! $application->wasRecentlyCreated) {
            return to_route('candidate.applications.edit', $application)->with('notice', 'This job is already in your tracker. Review the existing entry before updating it.');
        }

        if ($application->follow_up_on) {
            PortalChanged::notify($request->user());
        }

        return to_route('candidate.applications.index', $application->status->closed() ? ['status' => $application->status->value] : [])
            ->with('notice', 'Job added to your application tracker.');
    }

    public function edit(Request $request, int $id): View
    {
        $application = $request->user()->applications()->withListing()->findOrFail($id);

        return view('candidate.application', ['application' => $application, 'job' => $application->listing(),
            'kind' => $application->job_listing_id ? 'direct' : 'partner']);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $application = DB::transaction(function () use ($request, $id) {
            $item = $request->user()->applications()->lockForUpdate()->findOrFail($id);
            $item->fill($this->values($request, $item));
            // An edited application is private history, independent of the bookmark.
            $item->saved_job_id = null;
            if ($item->isDirty('follow_up_on')) {
                $item->reminded_at = null;
            }
            $item->save();
            if ($item->follow_up_on || $item->wasChanged('follow_up_on')) {
                PortalChanged::notify($request->user());
            }

            return $item;
        });

        return to_route('candidate.applications.index', $application->status->closed() ? ['status' => $application->status->value] : [])
            ->with('notice', 'Application updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $entry = $request->user()->applications()->findOrFail($id);
        $entry->delete();
        if ($entry->follow_up_on) {
            PortalChanged::notify($request->user());
        }

        return to_route('candidate.applications.index')->with('notice', 'Tracker entry removed. Any saved bookmark is unchanged.');
    }

    private function visibleJob(string $kind, int $id): JobListing|ExternalJob
    {
        return ($kind === 'direct' ? JobListing::visible()->with('employer') : ExternalJob::visible()->with('source'))->findOrFail($id);
    }

    private function values(Request $request, JobApplication $item, bool $outside = false): array
    {
        $today = now(JobApplication::TIMEZONE)->toDateString();
        $unchanged = $item->follow_up_on && $item->follow_up_on->toDateString() === $request->post('follow_up_on');
        $values = validator($request->post(), [
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
            'priority' => ['sometimes', 'required', Rule::in(array_keys(JobApplication::PRIORITIES))],
            'label' => [$outside ? 'required' : 'sometimes', $outside || $item->private_company ? 'required' : 'nullable', 'string', 'max:150'],
            'private_company' => $outside || $item->private_company ? [$outside ? 'required' : 'sometimes', 'required', 'string', 'max:150'] : ['exclude'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'applied_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', Rule::unless($unchanged, 'after_or_equal:'.$today)],
        ], [
            'applied_on.before_or_equal' => 'The application date cannot be in the future.',
            'follow_up_on.after_or_equal' => 'Choose today or a future date for a new follow-up.',
        ])->validate();

        $status = ApplicationStatus::from($values['status']);
        if ($status->closed()) {
            $values['follow_up_on'] = null;
        }
        if ($status === ApplicationStatus::Saved) {
            $values['applied_on'] = null;
        } elseif ($status === ApplicationStatus::Applied && empty($values['applied_on']) && (array_key_exists('applied_on', $values) || ! $item->applied_on)) {
            $values['applied_on'] = $today;
        }

        return $values;
    }
}
