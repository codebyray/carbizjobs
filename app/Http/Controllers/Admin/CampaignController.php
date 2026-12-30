<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\CampaignLink;
use App\Models\MarketingCampaign;
use App\Services\CampaignAnalytics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CampaignController
{
    public function index(Request $request, CampaignAnalytics $analytics): View
    {
        $data = $request->validate([
            'days' => 'sometimes|integer|in:7,30,90',
            'campaign' => 'sometimes|integer|min:1',
        ]);
        $campaign = isset($data['campaign']) ? MarketingCampaign::findOrFail($data['campaign']) : null;

        $report = $analytics->report((int) ($data['days'] ?? 30), $campaign);
        if ($campaign && $request->user()->can('subscriptions.manage')) {
            $report['spend'] = DB::table('campaign_spend')->where('marketing_campaign_id', $campaign->id)
                ->whereBetween('day', [$report['start']->toDateString(), $report['end']->toDateString()])
                ->orderByDesc('day')->pluck('amount_cents', 'day');
        }

        return view('admin.campaigns', $report);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => ['required', 'string', 'max:80', 'regex:'.CampaignLink::FORMAT, 'unique:marketing_campaigns,slug'],
        ]);
        $campaign = DB::transaction(function () use ($request, $data) {
            $campaign = MarketingCampaign::create($data);
            $this->audit($request, $campaign, 'campaign-created', [], $data);

            return $campaign;
        });

        return $this->detail($request, $campaign, 'Campaign created. Generate your first link.');
    }

    public function update(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required_without:active|prohibits:active|string|max:100',
            'active' => 'required_without:name|boolean',
        ]);
        DB::transaction(function () use ($request, $campaign, $data) {
            $locked = MarketingCampaign::lockForUpdate()->findOrFail($campaign->id);
            $before = $locked->only('name', 'active');
            $locked->forceFill($data);
            if ($locked->isDirty()) {
                $locked->save();
                $this->audit($request, $locked, 'campaign-updated', $before, $locked->only('name', 'active'));
            }
        });

        return $this->detail($request, $campaign, 'Campaign updated.');
    }

    public function link(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $rules = ['destination' => ['required', 'string', Rule::in(array_keys(CampaignLink::destinations()))]];
        foreach (CampaignLink::TAGS as $key => $limit) {
            $rules[$key] = [
                in_array($key, ['source', 'medium'], true) ? 'required' : 'nullable',
                'string', 'max:'.$limit, 'regex:'.CampaignLink::FORMAT,
            ];
        }
        $data = $request->validate($rules);
        $data['term'] ??= '';
        $data['content'] ??= '';

        DB::transaction(function () use ($request, $campaign, $data) {
            $locked = MarketingCampaign::lockForUpdate()->findOrFail($campaign->id);
            if (! $locked->active) {
                throw ValidationException::withMessages(['campaign' => 'Resume the campaign before generating a new link.']);
            }
            $link = $locked->links()->firstOrCreate($data);
            if ($link->wasRecentlyCreated) {
                $this->audit($request, $locked, 'campaign-link', [], $data);
            } else {
                throw ValidationException::withMessages(['source' => 'This link already exists. Copy it from the links below.']);
            }
        });

        return $this->detail($request, $campaign, 'Campaign link ready to copy.');
    }

    public function spend(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('UTC')->subDays(179)->toDateString(), 'before_or_equal:'.now('UTC')->toDateString()],
            'remove' => ['sometimes', 'accepted'],
            'amount' => ['exclude_with:remove', 'required', 'string', 'regex:/^\d{1,7}(\.\d{1,2})?$/D'],
        ]);

        $cents = null;
        if (! isset($data['remove'])) {
            [$whole, $fraction] = array_pad(explode('.', $data['amount']), 2, '');
            $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        }

        DB::transaction(function () use ($request, $campaign, $data, $cents) {
            $locked = MarketingCampaign::lockForUpdate()->findOrFail($campaign->id);
            $key = ['marketing_campaign_id' => $locked->id, 'day' => $data['day']];
            $before = DB::table('campaign_spend')->where($key)->value('amount_cents');
            if ($before === $cents) {
                return;
            }
            if ($cents === null) {
                DB::table('campaign_spend')->where($key)->delete();
            } else {
                DB::table('campaign_spend')->updateOrInsert($key, ['amount_cents' => $cents]);
            }
            $this->audit($request, $locked, 'campaign-spend', ['amount_cents' => $before],
                ['day' => $data['day'], 'amount_cents' => $cents]);
        });

        return $this->detail($request, $campaign, $cents === null ? 'Spend entry removed.' : 'Campaign spend saved.');
    }

    private function audit(Request $request, MarketingCampaign $campaign, string $action, array $before, array $after): void
    {
        $event = AdminAuditEvent::begin($request->user(), $campaign, $action);
        $event->compare($before, $after);
        $event->finish('completed');
    }

    private function detail(Request $request, MarketingCampaign $campaign, string $message): RedirectResponse
    {
        $days = $request->integer('days', 30);

        return to_route('admin.analytics.campaigns', [
            'campaign' => $campaign->id, 'days' => in_array($days, [7, 30, 90], true) ? $days : 30,
        ])->with('notice', $message);
    }
}
