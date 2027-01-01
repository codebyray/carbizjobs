<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PromotionType;
use App\Enums\SocialProvider;
use App\Models\AdminAuditEvent;
use App\Models\FoundingEmployer;
use App\Models\PlatformSetting;
use App\Services\SocialAnalytics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PlatformSettingsController
{
    public function edit(): View
    {
        $settings = PlatformSetting::findOrFail(1);

        return view('admin.platform', ['revision' => $settings->revision, 'options' => $settings->options + PlatformSetting::defaults()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [
            'revision' => 'required|integer|min:1',
            'referral_type' => ['required', Rule::enum(PromotionType::class)],
            'referral_limit' => 'required|integer|between:1,100',
            'referral_days' => 'required|integer|between:1,365',
            'founding_limit' => 'required|integer|between:1,10000',
            'listing_days' => 'required|integer|between:2,365',
            'highlighted_days' => 'required|integer|min:1|lt:listing_days',
            'featured_days' => 'required|integer|min:1|lt:listing_days',
            'contact_email' => 'nullable|string|email|max:254',
            'contact_phone' => ['nullable', 'string', 'regex:/^[0-9()+. -]{7,30}$/', 'regex:/[0-9]/'],
        ] + array_fill_keys(array_keys(PlatformSetting::SWITCHES), 'required|boolean');
        foreach (PromotionType::cases() as $type) {
            $rules[$type->value.'_price'] = 'required|numeric|decimal:0,2|between:0.50,9999.99';
        }
        $data = $request->validate($rules);
        $options = [];
        foreach (PlatformSetting::SWITCHES as $key => $label) {
            $options[$key] = $request->boolean($key);
        }
        foreach (PromotionType::cases() as $type) {
            $options[$type->value.'_cents'] = (int) round(100 * $data[$type->value.'_price']);
        }
        $options['referral_type'] = $data['referral_type'];
        foreach (['referral_limit', 'referral_days', 'founding_limit', 'listing_days', 'highlighted_days', 'featured_days'] as $key) {
            $options[$key] = (int) $data[$key];
        }
        foreach (['contact_email', 'contact_phone'] as $key) {
            $options[$key] = $data[$key] ?? null;
        }

        $this->save($request, (int) $data['revision'], $options);

        return to_route('admin.platform.edit')->with('notice', 'Platform settings saved.');
    }

    public function social(): View
    {
        $settings = PlatformSetting::findOrFail(1);
        request()->attributes->set(PlatformSetting::class, $settings->options);

        return view('admin.social-providers', [
            'revision' => $settings->revision, 'providers' => SocialProvider::cases(),
            'modes' => SocialProvider::MODES, 'connections' => SocialAnalytics::connections(),
            'dependencies' => SocialAnalytics::dependencies(),
            'staffLinks' => DB::table('connected_accounts')->where('staff', true)
                ->selectRaw('provider, count(*) as total')->groupBy('provider')->pluck('total', 'provider'),
        ]);
    }

    public function updateSocial(Request $request, SocialProvider $provider): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'audience' => 'sometimes|in:member,staff',
            'mode' => ['required', 'string', Rule::in(array_keys(SocialProvider::MODES))],
        ]);
        $staff = ($data['audience'] ?? 'member') === 'staff';
        $this->save($request, (int) $data['revision'], [$provider->setting($staff) => $data['mode']], $provider);

        return to_route('admin.platform.social')->with('notice', $provider->label().($staff ? ' staff' : '').' policy saved.');
    }

    private function save(Request $request, int $revision, array $options, ?SocialProvider $provider = null): void
    {
        DB::transaction(function () use ($revision, $request, $options, $provider) {
            $settings = PlatformSetting::lockForUpdate()->findOrFail(1);
            if ($settings->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Settings changed in another session. Reload before saving.']);
            }

            if ($provider) {
                $request->attributes->set(PlatformSetting::class, $settings->options);
                if (($options[$provider->setting()] ?? null) === 'paused' && $provider->available()
                    && (SocialAnalytics::dependencies()[$provider->value] ?? 0) > 0) {
                    throw ValidationException::withMessages(['mode' => 'Some members rely on '.$provider->label().' as their only sign-in method. Choose Sign-in only until they have a backup.']);
                }
            } elseif ($options['founding_limit'] < FoundingEmployer::enrolledCount()) {
                throw ValidationException::withMessages(['founding_limit' => 'The limit cannot be lower than the number of enrolled companies.']);
            }

            $before = $settings->options + PlatformSetting::defaults();
            $options += $before;
            if ($before != $options) {
                $settings->options = $options;
                $settings->revision++;
                $settings->saveOrFail();
                $event = AdminAuditEvent::begin($request->user(), $settings, $provider ? 'social-provider' : 'platform-settings');
                $event->compare($before, $options);
                $event->finish('completed');
            }
        });
        $request->attributes->remove(PlatformSetting::class);
    }
}
