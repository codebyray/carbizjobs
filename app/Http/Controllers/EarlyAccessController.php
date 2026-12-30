<?php

namespace App\Http\Controllers;

use App\Models\EarlyAccessInvitation;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\MarketingAttribution;
use App\Services\ReferralProgram;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class EarlyAccessController
{
    public function index(): View
    {
        return view('early-access', ['modes' => collect(PlatformSetting::registrationModes())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', Rule::in(EarlyAccessInvitation::ROLES)],
            'email' => 'required|string|email|max:255',
        ]);

        if (PlatformSetting::registrationMode($data['role']) !== 'invite') {
            return back()->withErrors(['role' => 'The waitlist for this account type is closed.']);
        }

        $data['email'] = Str::lower($data['email']);
        if (! User::where('email', $data['email'])->exists()) {
            EarlyAccessInvitation::firstOrCreate($data, [
                'marketing_visit_id' => MarketingAttribution::current(),
                'referral_link_id' => ReferralProgram::sessionLink($data['role'])?->id,
            ]);
        }

        return to_route('early-access', ['role' => $data['role']])
            ->with('notice', 'Thanks for your interest. We’ll email you if your request is approved.');
    }

    public function open(Request $request, string $token): RedirectResponse
    {
        $request->session()->forget(EarlyAccessInvitation::SESSION);
        $digest = hash('sha256', $token);
        $invitation = EarlyAccessInvitation::grant($digest);
        if (! $invitation) {
            return to_route('early-access')->withErrors(['invitation' => EarlyAccessInvitation::INVALID]);
        }
        if (PlatformSetting::registrationMode($invitation->role) === 'paused') {
            return to_route('early-access')->withErrors(['invitation' => 'Registration is paused. Try your invitation again later.']);
        }

        $request->session()->put(EarlyAccessInvitation::SESSION, $digest);

        return to_route('register', ['invited' => 1]);
    }
}
