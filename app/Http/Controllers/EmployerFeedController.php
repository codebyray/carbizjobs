<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Jobs\RefreshEmployerFeed;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Services\Feeds\FeedAddress;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployerFeedController
{
    public function index(Request $request): View
    {
        $admin = $request->routeIs('admin.*');
        $feeds = EmployerFeed::with('employer')->whereHas('employer', function ($q) use ($request, $admin) {
            if (! $admin) {
                $q->where('user_id', $request->user()->id);
            }
        })->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->paginate(15);
        $companies = $admin ? collect() : $request->user()->employers()->where('status', EmployerStatus::Active)
            ->whereNotIn('id', EmployerFeed::select('employer_id'))->orderBy('name')->get();

        return view('employer.feeds-index', compact('admin', 'feeds', 'companies'));
    }

    public function show(Request $request, EmployerFeed $feed): View
    {
        $admin = $request->routeIs('admin.*');
        abort_unless($feed->employer && ($admin || $feed->employer->user_id === $request->user()->id), 404);
        $runs = $feed->runs()->latest('id')->paginate(10)->appends($request->only('jobs'));
        $listings = $feed->listings()->where('employer_id', $feed->employer_id)
            ->latest('updated_at')->latest('id')->paginate(10, pageName: 'jobs')->appends($request->only('page'));

        return view('employer.feed', compact('admin', 'feed', 'runs', 'listings'));
    }

    public function save(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'company' => 'required|integer|min:1',
            'revision' => 'required|integer|min:0',
            'format' => 'required|in:json,xml',
            'url' => ['required', 'string', 'max:1024', 'bail', function ($key, $value, $fail) {
                if (! FeedAddress::valid($value)) {
                    $fail('Use a public HTTPS URL with a plain path, without credentials, ports or query parameters.');
                }
            }],
            'application_host' => ['required', 'string', 'max:253', 'bail', function ($key, $value, $fail) {
                if (str_contains($value, '/') || ! FeedAddress::valid('https://'.$value)) {
                    $fail('Enter a public application hostname such as careers.example.com.');
                }
            }],
        ]);

        $feed = DB::transaction(function () use ($request, $input) {
            $company = $request->user()->employers()->where('status', EmployerStatus::Active)
                ->lockForUpdate()->findOrFail($input['company']);
            $feed = EmployerFeed::where('employer_id', $company->id)->lockForUpdate()->first() ?? new EmployerFeed;
            $this->checkRevision($feed, (int) $input['revision']);
            $feed->employer_id = $company->id;
            $feed->format = $input['format'];
            $feed->url = $input['url'];
            $feed->application_host = strtolower($input['application_host']);
            if ($feed->exists && ! $feed->isDirty() && $feed->status !== 'rejected') {
                throw ValidationException::withMessages(['url' => 'No feed settings changed.']);
            }
            $feed->status = 'pending';
            $feed->revision = (int) $input['revision'] + 1;
            $feed->reviewed_by = $feed->reviewed_at = $feed->notes = null;
            $feed->last_success_at = $feed->failing_since = null;
            $feed->saveOrFail();
            NoticeCenter::admins(NoticeTopic::Feeds, 'Employer feed awaiting approval',
                $company->name.' submitted a job feed for review.', 'admin.employer-feeds.show', [$feed->id], $request->user()->id);

            return $feed;
        });

        return to_route('employer.feeds.show', $feed)->with('notice', 'Feed submitted for approval. Sync starts after approval.');
    }

    public function manage(Request $request, EmployerFeed $feed): RedirectResponse
    {
        $input = $request->validate(['revision' => 'required|integer', 'action' => 'required|in:pause,resume,sync']);
        $action = $input['action'];
        $current = DB::transaction(function () use ($request, $feed, $action, $input) {
            $request->user()->employers()->lockForUpdate()->findOrFail($feed->employer_id);
            $current = EmployerFeed::lockForUpdate()->findOrFail($feed->id);
            $this->checkRevision($current, (int) $input['revision']);
            abort_unless($current->status === ($action === 'resume' ? 'paused' : 'active'), 403);
            abort_unless($action === 'pause' || $current->eligible(), 403);
            if ($action !== 'sync') {
                $current->status = $action === 'pause' ? 'paused' : 'active';
                $current->revision++;
                $current->saveOrFail();
            }

            return $current;
        });

        if ($action !== 'pause') {
            RefreshEmployerFeed::dispatch($current->id, $current->revision, 'manual');
        }

        return back()->with('notice', $action === 'pause' ? 'Sync paused. Existing jobs keep their closing dates.' : 'Sync requested. Refresh to see the latest run.');
    }

    public function review(Request $request, EmployerFeed $feed): RedirectResponse
    {
        $input = $request->validate([
            'revision' => 'required|integer', 'decision' => 'required|in:approve,reject,revoke',
            'notes' => 'required_unless:decision,approve|nullable|string|max:1000',
        ]);
        $decision = $input['decision'];
        $current = DB::transaction(function () use ($request, $feed, $decision, $input) {
            $company = Employer::lockForUpdate()->findOrFail($feed->employer_id);
            abort_if($company->user_id === $request->user()->id, 403);
            $current = EmployerFeed::lockForUpdate()->findOrFail($feed->id);
            $this->checkRevision($current, (int) $input['revision']);
            abort_unless($decision === 'revoke' ? in_array($current->status, ['active', 'paused'], true) : $current->status === 'pending', 403);
            abort_if($decision === 'approve' && ! $current->eligible(), 403);
            $event = AdminAuditEvent::begin($request->user(), $current, 'employer-feed-'.$decision);
            $previous = $current->status;
            $current->status = $decision === 'approve' ? 'active' : 'rejected';
            $current->reviewed_at = now();
            $current->reviewed_by = $request->user()->id;
            $current->notes = $input['notes'] ?? null;
            $current->revision++;
            $current->saveOrFail();
            if ($decision !== 'approve') {
                $current->listings()->where('employer_id', $company->id)->whereIn('status', [ListingStatus::Published, ListingStatus::Pending])
                    ->lockForUpdate()->eachById(function ($job) {
                        $job->status = ListingStatus::Archived;
                        $job->saveOrFail();
                    });
            }
            $event->compare(['Status' => $previous], ['Status' => $current->status, 'Revision' => $current->revision]);
            $event->comment = $current->notes;
            $event->finish('completed');
            NoticeCenter::send($company->user, NoticeTopic::Listings,
                $decision === 'approve' ? 'Job feed approved' : 'Job feed needs attention',
                $company->name.' · Review your feed status and import history.', 'employer.feeds.show', [$current->id]);

            return $current;
        });
        if ($decision === 'approve') {
            RefreshEmployerFeed::dispatch($current->id, $current->revision, 'approval');
        }

        return back()->with('notice', $decision === 'approve' ? 'Feed approved. First sync requested.' : 'Feed disabled. The employer has been notified.');
    }

    private function checkRevision(EmployerFeed $feed, int $revision): void
    {
        if (($feed->exists ? $feed->revision : 0) !== $revision) {
            throw ValidationException::withMessages(['revision' => 'The feed changed. Refresh and review the current settings.']);
        }
    }
}
