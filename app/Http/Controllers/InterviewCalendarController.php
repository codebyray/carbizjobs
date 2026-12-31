<?php

namespace App\Http\Controllers;

use App\Models\CalendarConnection;
use App\Models\User;
use App\Services\InterviewCalendarProvider as Provider;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InterviewCalendarController
{
    public function connect(Request $request, string $provider): RedirectResponse
    {
        abort_unless(Provider::configured($provider), 404);
        $state = Str::random(64);
        $verifier = Str::random(80);
        $request->session()->put("calendar.$provider", [
            'state' => $state, 'verifier' => $verifier, 'user' => $request->user()->id,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away(Provider::authorization($provider, $state, $verifier));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $return = to_route('interviews.availability')->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
        $grant = $request->session()->pull("calendar.$provider");
        $state = $request->query('state');
        $code = $request->query('code');
        // Keep authorization codes out of the session's previous URL.
        $request->server->set('QUERY_STRING', '');
        $request->query->replace([]);
        $user = $request->user()->id;
        if (! Provider::configured($provider) || ! $grant || $grant['user'] !== $user || $grant['expires'] <= now()->timestamp
            || ! is_string($state) || ! hash_equals($grant['state'], $state) || ! is_string($code) || blank($code)) {
            return $return->withErrors(['calendar' => 'Calendar connection cancelled or expired. Start again from Availability.']);
        }
        try {
            $tokens = Provider::exchange($provider, $code, $grant['verifier']);
        } catch (ValidationException $e) {
            return $return->withErrors($e->errors());
        }

        DB::transaction(function () use ($user, $provider, $tokens) {
            User::lockForUpdate()->findOrFail($user);
            CalendarConnection::where('user_id', $user)->where('provider', $provider)->delete();
            CalendarConnection::forceCreate($tokens + ['user_id' => $user, 'provider' => $provider, 'checked_at' => now()]);
        });

        return $return->with('notice', Provider::NAMES[$provider].' connected.');
    }

    public function check(Request $request, string $provider): RedirectResponse
    {
        $connection = CalendarConnection::where('user_id', $request->user()->id)->where('provider', $provider)->firstOrFail();
        $now = CarbonImmutable::now('UTC');
        Provider::busy($connection, [[$now, $now->addDay()]]);

        return to_route('interviews.availability')->with('notice', Provider::NAMES[$provider].' is working.');
    }

    public function disconnect(Request $request, string $provider): RedirectResponse
    {
        $request->session()->forget("calendar.$provider");
        DB::transaction(function () use ($request, $provider) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            CalendarConnection::where('user_id', $user->id)->where('provider', $provider)->firstOrFail()->delete();
        });

        return to_route('interviews.availability')->with('notice', Provider::NAMES[$provider].' disconnected.');
    }
}
