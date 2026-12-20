<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SyncJobFeed;
use App\Models\JobImportRun;
use App\Models\JobSource;
use App\Models\ProviderMonth;
use App\Services\Feeds\FeedException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

        if ($action === 'pause') {
            JobSource::where('slug', $slug)->update(['is_enabled' => false]);

            return to_route('admin.feeds.index')->with('notice', 'Feed paused. Its jobs are hidden immediately.');
        }

        $source = JobSource::provider($slug);
        if ($source->driver() === 'live') {
            abort_unless($action === 'enable', 422);
            $source->forceFill(['is_enabled' => true])->save();

            return to_route('admin.feeds.index')->with('notice', 'Live search enabled.');
        }

        try {
            $run = $sync->run($slug, enable: $action === 'enable', preview: $action === 'preview');
        } catch (FeedException $error) {
            return to_route('admin.feeds.index')->withErrors(['feed' => $error->getMessage()]);
        }

        $notice = $action === 'preview' ? 'Preview only. No listings changed.' : 'Feed updated.';

        return to_route('admin.feeds.index')->with('sample', $run->sample)->with('notice', $notice." {$run->imported} eligible · {$run->skipped} skipped.");
    }
}
