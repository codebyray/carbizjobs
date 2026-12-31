<?php

namespace App\Http\Controllers;

use App\Jobs\DeliverPush;
use App\Models\PushDevice;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PushDeviceController
{
    public function store(Request $request): JsonResponse
    {
        $user = $this->member($request);
        abort_unless(PushDevice::configured(), 503);
        abort_unless($request->isJson() && $request->expectsJson(), 400);
        $options = $this->options($request, $user);
        $subscription = $request->validate([
            'subscription' => ['required', 'array:endpoint,keys'],
            'subscription.endpoint' => ['bail', 'required', 'string', 'max:2048', function ($key, $value, $fail) {
                if (! PushDevice::acceptsEndpoint($value)) {
                    $fail('This browser’s push provider is not supported.');
                }
            }],
            'subscription.keys' => ['required', 'array:p256dh,auth'],
            'subscription.keys.p256dh' => ['required', 'string', 'regex:/\AB[A-P][A-Za-z0-9_-]{85}\z/'],
            'subscription.keys.auth' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{22}\z/'],
        ])['subscription'];

        $fingerprint = hash('sha256', $subscription['endpoint']);
        try {
            $device = DB::transaction(function () use ($user, $request, $options, $subscription, $fingerprint) {
                $account = User::lockForUpdate()->findOrFail($user->id);
                abort_unless(PushDevice::eligible($account) && (int) $user->moderation_version === (int) $account->moderation_version, 403);
                $devices = PushDevice::where('user_id', $user->id);
                $device = (clone $devices)->where('endpoint_hash', $fingerprint)->first();
                if ($device) {
                    abort_unless(hash_equals($device->subscription['keys']['auth'], $subscription['keys']['auth'])
                        && hash_equals($device->subscription['keys']['p256dh'], $subscription['keys']['p256dh']), 409);
                }
                if ($previous = $request->cookie(PushDevice::COOKIE)) {
                    (clone $devices)->whereKey($previous)->where('endpoint_hash', '!=', $fingerprint)->delete();
                }
                abort_if(! $device && $devices->count() >= 10, 422, 'Remove a device before adding another.');
                $device ??= new PushDevice;
                $device->forceFill($options + [
                    'user_id' => $user->id, 'activity_id' => session('security_session'),
                    'version' => (int) $account->moderation_version,
                    'endpoint_hash' => $fingerprint, 'subscription' => $subscription,
                ])->saveOrFail();

                return $device;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'This subscription is already in use.');
        }

        $request->session()->flash('notice', 'Push notifications enabled for this browser.');

        return response()->json(['id' => $device->id])->cookie(PushDevice::COOKIE, $device->id, 525600);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $device = $this->device($request, $id);
        $device->forceFill($this->options($request, $request->user()))->saveOrFail();

        return to_route('notifications.preferences')->with('notice', 'Device preferences saved.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $device = $this->device($request, $id);
        $device->delete();
        $response = to_route('notifications.preferences')->with('notice', 'Device removed. Push notifications stopped.');
        if ($request->cookie(PushDevice::COOKIE) === $id) {
            $response->withoutCookie(PushDevice::COOKIE)->with('push_removed', $device->endpoint_hash);
        }

        return $response;
    }

    public function test(Request $request, string $id): RedirectResponse
    {
        $device = $this->device($request, $id);
        abort_unless(PushDevice::configured() && $device->version === (int) $request->user()->moderation_version, 409);
        DeliverPush::dispatch($device->id);

        return to_route('notifications.preferences')->with('notice', 'Test notification queued for '.$device->name.'.');
    }

    private function member(Request $request): User
    {
        abort_unless(config('fortify.domain') === $request->getHost() && PushDevice::eligible($request->user()), 403);

        return $request->user();
    }

    private function device(Request $request, string $id): PushDevice
    {
        return PushDevice::where('user_id', $this->member($request)->id)->findOrFail($id);
    }

    private function options(Request $request, User $user): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'topics' => ['required', 'array', 'list', 'min:1', 'max:24'],
            'topics.*' => ['string', 'distinct', Rule::in(array_keys(PushDevice::choices($user)))],
        ]);
    }
}
