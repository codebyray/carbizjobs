<?php

namespace App\Http\Controllers;

use App\Notifications\ConfirmAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

final class ConfirmAccountAccessController
{
    public function send(Request $request): RedirectResponse
    {
        $key = $this->key($request);
        $code = (string) random_int(10000000, 99999999);
        $expires = now()->addMinutes(ConfirmAccountAccess::MINUTES);

        $request->user()->notify(new ConfirmAccountAccess($code));
        Cache::put($key, ['hash' => Hash::make($code), 'expires' => $expires->timestamp, 'attempts' => 0], $expires);
        $request->session()->put('email_confirmation.sent', $expires->timestamp);

        return to_route('password.confirm')->with('status', 'Check your email for an eight-digit code.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $key = $this->key($request);
        $challenge = Cache::get($key);
        $code = $request->input('confirmation_code');

        if (! $challenge || $challenge['expires'] <= now()->timestamp || ! is_string($code)
            || ! preg_match('/^[0-9]{8}$/D', $code) || ! Hash::check($code, $challenge['hash'])) {
            if ($challenge && $challenge['expires'] > now()->timestamp && ++$challenge['attempts'] < 5) {
                Cache::put($key, $challenge, $challenge['expires'] - now()->timestamp);
            } else {
                Cache::forget($key);
                $request->session()->forget('email_confirmation.sent');
            }

            return to_route('password.confirm')->withErrors(['confirmation_code' => 'Invalid or expired code. Use the latest code or request another.']);
        }

        Cache::forget($key);
        $request->session()->regenerate(true);
        $request->session()->passwordConfirmed();
        $request->session()->put('email_confirmation', [
            'user' => $request->user()->id, 'version' => (int) $request->user()->moderation_version,
            'email' => $request->user()->email, 'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->intended(route('security.edit'));
    }

    private function key(Request $request): string
    {
        $user = $request->user();
        abort_if($user->hasPassword(), 403);

        return 'account-confirmation:'.hash('sha256', implode('|', [
            $request->session()->getId(), $user->id, (int) $user->moderation_version, $user->email,
        ]));
    }
}
