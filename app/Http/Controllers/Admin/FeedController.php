<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SyncJobFeed;
use App\Models\AdminAuditEvent;
use App\Models\JobImportRun;
use App\Models\JobSource;
use App\Models\ProviderMonth;
use App\Services\Feeds\FeedException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedController
{
    public function index(): View
    {
        $names = collect(config('job-feeds'))->map(fn ($feed) => $feed['name']);
        $sources = JobSource::whereIn('slug', $names->keys())
            ->withCount(['externalJobs as visible_count' => fn ($q) => $q->visible()])
            ->get()->keyBy('slug');
        $runs = JobImportRun::whereIn('job_source_id', $sources->pluck('id'))
            ->with('source')->latest('id')->paginate(12);

        $usage = ProviderMonth::where('month', now('UTC')->startOfMonth()->toDateString())->get()->keyBy('slug');
        foreach ($names as $slug => $name) {
            if (! $sources->has($slug)) {
                $sources->put($slug, JobSource::provider($slug));
            }
        }

        return view('admin.feeds', compact('names', 'sources', 'runs', 'usage'));
    }

    public function update(Request $request, string $slug, SyncJobFeed $sync): RedirectResponse
    {
        abort_unless(isset(config('job-feeds')[$slug]), 404);
        $action = $request->validate(['action' => ['required', 'in:enable,sync,pause,preview']])['action'];

        $source = JobSource::provider($slug);
        if ($action === 'pause' || $source->driver() === 'live') {
            abort_unless(in_array($action, ['pause', 'enable'], true), 422);
            DB::transaction(function () use ($request, $source, $action) {
                $feed = $source->exists ? JobSource::lockForUpdate()->findOrFail($source->id) : $source;
                $enabled = $action === 'enable';
                $before = (bool) $feed->is_enabled;
                if ($feed->exists || $enabled) {
                    $feed->forceFill(['is_enabled' => $enabled])->saveOrFail();
                }
                $event = AdminAuditEvent::begin($request->user(), $feed, 'feed-'.$action);
                $event->compare(['Enabled' => $before], ['Enabled' => $enabled]);
                $event->finish('completed');
            });

            return to_route('admin.feeds.index')->with('notice', $action === 'pause'
                ? 'Feed paused. Its jobs are hidden immediately.' : 'Live search enabled.');
        }

        // Imports perform network requests. Record the request before starting, outside a database lock.
        $event = AdminAuditEvent::begin($request->user(), $source, 'feed-'.$action);
        try {
            $run = $sync->run($slug, enable: $action === 'enable', preview: $action === 'preview');
        } catch (FeedException $error) {
            $event->finish('failed');

            return to_route('admin.feeds.index')->withErrors(['feed' => $error->getMessage()]);
        } catch (\Throwable $error) {
            $event->finish('failed');

            throw $error;
        }

        $event->subject_id = $run->job_source_id ?? $event->subject_id;
        $results = ['Import run' => $run->id, 'Eligible' => $run->imported, 'Skipped' => $run->skipped, 'Removed' => $run->removed];
        $event->compare($action === 'enable' ? ['Enabled' => (bool) $source->is_enabled] : [],
            $action === 'enable' ? ['Enabled' => true] + $results : $results);
        $event->finish('completed');

        $notice = $action === 'preview' ? 'Preview only. No listings changed.' : 'Feed updated.';

        return to_route('admin.feeds.index')->with('sample', $run->sample)->with('notice', $notice." {$run->imported} eligible · {$run->skipped} skipped.");
    }
}
