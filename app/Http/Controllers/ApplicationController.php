<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Models\ExternalJob;
use App\Models\JobApplication;
use App\Models\JobListing;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ApplicationController
{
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

            return $item;
        });

        return to_route('candidate.applications.index', $application->status->closed() ? ['status' => $application->status->value] : [])
            ->with('notice', 'Application updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $request->user()->applications()->findOrFail($id)->delete();

        return to_route('candidate.applications.index')->with('notice', 'Tracker entry removed. Any saved bookmark is unchanged.');
    }

    private function visibleJob(string $kind, int $id): JobListing|ExternalJob
    {
        return ($kind === 'direct' ? JobListing::visible()->with('employer') : ExternalJob::visible()->with('source'))->findOrFail($id);
    }

    private function values(Request $request, JobApplication $item): array
    {
        $today = now(JobApplication::TIMEZONE)->toDateString();
        $unchanged = $item->follow_up_on && $item->follow_up_on->toDateString() === $request->input('follow_up_on');
        $values = $request->validate([
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
            'label' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'applied_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', Rule::unless($unchanged, 'after_or_equal:'.$today)],
        ], [
            'applied_on.before_or_equal' => 'The application date cannot be in the future.',
            'follow_up_on.after_or_equal' => 'Choose today or a future date for a new follow-up.',
        ]);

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
