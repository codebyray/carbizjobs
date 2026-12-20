<?php

namespace App\Http\Controllers\Admin;

use App\Models\JobCategory;
use App\Models\JobSource;
use App\Models\ProviderMonth;
use App\Services\Feeds\FeedPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProviderController
{
    public function show(Request $request, string $slug): View
    {
        $source = JobSource::provider($slug);
        $settings = $source->policy()->values;
        $categories = $this->categories();
        $query = trim(mb_substr($request->string('search')->toString(), 0, 100));
        $jobs = $source->externalJobs()
            ->when($query !== '', fn ($q) => $q->where(fn ($row) => $row->where('title', 'like', "%$query%")->orWhere('company_name', 'like', "%$query%")))
            ->when($request->boolean('hidden'), fn ($q) => $q->whereNotNull('hidden_at'))
            ->with('category')->withCount('clicks')->latest('last_seen_at')->orderByDesc('id')->paginate(12)->withQueryString();
        $months = ProviderMonth::where('slug', $slug)->latest('month')->limit(12)->get();
        $usage = $months->firstWhere('month', now('UTC')->startOfMonth()->toDateString());

        return view('admin.provider', compact('source', 'settings', 'categories', 'query', 'jobs', 'months', 'usage'));
    }

    private function categories()
    {
        return JobCategory::where('is_active', true)->whereHas('department', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->pluck('name', 'slug');
    }

    public function settings(Request $request, string $slug): RedirectResponse
    {
        $source = JobSource::provider($slug);
        $api = $source->driver() === 'thejobsapi';
        $live = $source->driver() === 'live';
        $max = $api ? 500 : ($live ? 25 : 2500);
        $values = $request->validate([
            'priority' => 'required|integer|between:0,100',
            'batch_limit' => "required|integer|between:1,$max",
            'include' => [$api ? 'required' : 'nullable', 'string', 'max:700'],
            'exclude' => 'nullable|string|max:1000',
            'employers' => 'nullable|string|max:1500',
            'mapping' => 'nullable|string|max:3000',
        ] + ($live ? [] : [
            'lifetime_days' => [$api ? 'required' : 'nullable', 'integer', $api ? 'between:1,30' : 'between:1,365'],
            'retention_days' => 'nullable|integer|between:1,365',
        ]) + ($api ? [
            'monthly_records' => 'required|integer|between:1,1000000',
            'monthly_requests' => 'required|integer|between:1,500000',
        ] : []));
        $priority = (int) $values['priority'];
        unset($values['priority']);
        foreach (['batch_limit', 'monthly_records', 'monthly_requests', 'retention_days', 'lifetime_days'] as $numeric) {
            if (isset($values[$numeric])) {
                $values[$numeric] = (int) $values[$numeric];
            }
        }
        $policy = new FeedPolicy($source->driver(), $values);
        foreach (['include', 'exclude', 'employers'] as $field) {
            foreach ($policy->lines($field) as $phrase) {
                if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9 .,&\'\/+()-]{0,79}$/D', $phrase)) {
                    throw ValidationException::withMessages([$field => "Use one plain phrase per line in $field, up to 80 characters."]);
                }
            }
        }
        $categories = $this->categories();
        foreach ($policy->lines('mapping') as $rule) {
            if (! preg_match('/^([a-zA-Z0-9][a-zA-Z0-9 &.-]{0,79})=\s*([a-z0-9-]+)$/D', $rule, $matches) || ! $categories->has($matches[2])) {
                throw ValidationException::withMessages(['mapping' => 'Use one title phrase = active category slug per line.']);
            }
        }

        $lock = Cache::lock('jobs:sync:'.$slug, 600);
        if (! $lock->get()) {
            return back()->withInput()->withErrors(['feed' => 'An import is in progress. Save again when it finishes.']);
        }
        try {
            DB::transaction(function () use ($slug, $values, $priority, $policy, $api) {
                $source = JobSource::provider($slug);
                $previous = $source->policy();
                if ($api && $policy->lines('include') !== $previous->lines('include')) {
                    $source->sync_state = array_intersect_key($source->sync_state ?? [], ['expiry_day' => true]);
                }
                $source->forceFill(['priority' => $priority, 'settings' => $values])->save();
                // Apply tighter restrictions to existing records immediately, including outbound clicks.
                if ($previous->values != $policy->values) {
                    $source->externalJobs()->whereNull('withdrawn_at')->where('expires_at', '>', now())->eachById(function ($job) use ($policy) {
                        if (! $policy->allows($job->title, $job->company_name)) {
                            $job->withdrawn_at = now();
                        }
                        if ($days = $policy->values['lifetime_days']) {
                            $job->expires_at = $job->expires_at->min($job->published_at->addDays((int) $days));
                        }
                        if ($job->isDirty()) {
                            $job->save();
                        }
                    });
                }
            });
        } finally {
            $lock->release();
        }

        return to_route('admin.feeds.show', $slug)->with('notice', 'Provider settings saved. Category changes apply on import.');
    }

    public function visibility(Request $request, string $slug, int $job): RedirectResponse
    {
        $hide = $request->validate(['hidden' => 'required|boolean'])['hidden'];
        $listing = JobSource::provider($slug)->externalJobs()->findOrFail($job);
        $listing->forceFill(['hidden_at' => $hide ? now() : null])->save();

        return back()->with('notice', $hide ? 'Listing hidden until restored.' : 'Listing restored to normal eligibility checks.');
    }

    public function revenue(Request $request, string $slug): RedirectResponse
    {
        JobSource::provider($slug);
        $values = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now('UTC')->format('Y-m')],
            'revenue' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999'],
        ]);
        ProviderMonth::forProvider($slug, $values['month'].'-01')
            ->forceFill(['revenue_cents' => (int) round($values['revenue'] * 100)])->save();

        return to_route('admin.feeds.show', $slug)->with('notice', 'Monthly revenue updated from your statement.');
    }
}
