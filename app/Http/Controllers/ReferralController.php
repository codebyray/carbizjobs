<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Enums\PromotionType;
use App\Models\PlatformSetting;
use App\Models\Referral;
use App\Models\ReferralLink;
use App\Services\MarketingAttribution;
use App\Services\ReferralProgram;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ReferralController
{
    public function open(Request $request, string $code): RedirectResponse
    {
        $link = ReferralLink::where('code', $code)->firstOrFail();
        if (! PlatformSetting::option('referrals') || ! $link->eligible()) {
            return to_route('home')->with('notice', 'This referral link is no longer available.');
        }

        $mode = PlatformSetting::registrationMode($link->role);
        if ($mode !== 'paused' && ! $request->isMethod('HEAD') && ! $request->prefetch()
            && ! preg_match('/bot\b|crawler|spider|preview|slurp|facebookexternalhit|whatsapp|meta-externalagent/i', (string) $request->userAgent())) {
            ReferralProgram::visit($link);
            rescue(fn () => MarketingAttribution::memberReferral($request));
        }

        return to_route($mode === 'open' ? 'register' : 'early-access', ['role' => $link->role]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $companies = $user->can(['employer-portal', 'company.own.view'])
            ? $user->employers()->where('status', EmployerStatus::Active)->orderBy('name')->get(['id', 'name']) : collect();
        $links = ReferralLink::where('user_id', $user->id)
            ->withCount([
                'referrals as signups' => fn ($q) => $q->where('status', '!=', 'blocked'),
                'referrals as pending' => fn ($q) => $q->where('status', 'pending'),
                'referrals as earned' => fn ($q) => $q->where('status', 'rewarded'),
                'referrals as available' => fn ($q) => $q->inStatus('available'),
            ])->get()->keyBy(fn ($link) => $link->employer_id ?? 'candidate');

        return view('referrals', [
            'companies' => $companies, 'links' => $links, 'enabled' => PlatformSetting::option('referrals'),
            'type' => PromotionType::from(PlatformSetting::option('referral_type')),
            'limit' => PlatformSetting::option('referral_limit'), 'days' => PlatformSetting::option('referral_days'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'role' => 'required|in:candidate,employer', 'company' => 'exclude_unless:role,employer|required|integer|min:1',
        ]);
        $user = $request->user();
        abort_unless(PlatformSetting::option('referrals'), 403);
        $company = null;
        if ($data['role'] === 'employer') {
            abort_unless($user->can(['employer-portal', 'company.own.view']), 403);
            $company = $user->employers()->where('status', EmployerStatus::Active)->findOrFail($data['company']);
        } else {
            abort_unless($user->can('candidate-portal'), 403);
        }
        ReferralLink::issue($user, $company);

        return to_route('referrals.index')->with('notice', 'Your referral link is ready to share.');
    }

    public function report(Request $request): View
    {
        $filters = $request->validate([
            'role' => 'nullable|in:employer,candidate',
            'status' => ['nullable', Rule::in(array_keys(Referral::FILTERS))],
        ]);
        $links = ReferralLink::when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role));
        $rows = Referral::whereIn('referral_link_id', (clone $links)->select('id'));
        $totals = (clone $rows)->selectRaw("count(case when status <> 'blocked' then 1 end) as signups,
            count(case when status = 'rewarded' then 1 end) as earned")->first();
        $redeemed = (clone $rows)->inStatus('redeemed')->count();
        $rows->when($filters['status'] ?? null, fn ($q, $status) => $q->inStatus($status))
            ->with('link')->withExists('order');
        if ($request->user()->can('employers.view')) {
            $rows->with('link.company:id,name');
        }

        return view('admin.referrals', [
            'visits' => $links->sum('visits'), 'totals' => $totals, 'redeemed' => $redeemed,
            'filters' => $filters, 'rows' => $rows->latest('id')->paginate(20)->withQueryString(),
        ]);
    }
}
