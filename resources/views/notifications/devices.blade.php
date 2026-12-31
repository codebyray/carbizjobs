@php
    $configured = \App\Models\PushDevice::configured();
    $current = $devices->firstWhere('id', request()->cookie(\App\Models\PushDevice::COOKIE));
@endphp

<section id="push-devices" class="em-card push-card" aria-labelledby="push-title"
    data-removed="{{ session('push_removed') }}" data-current="{{ $current?->endpoint_hash }}"
    data-key="{{ $configured ? config('services.push.publicKey') : '' }}">
    <header>
        <span class="push-symbol"><flux:icon.bell-alert class="size-6" /></span>
        <div>
            <h2 id="push-title">Push notifications</h2>
            <p>Get a private alert when a selected update arrives in your inbox. Details stay inside the app.</p>
        </div>
    </header>
    <div class="push-setup">
        <p data-push-status role="status">{{ $configured ? 'Checking browser support…' : 'Push delivery is unavailable right now.' }}</p>
        @if ($configured && $choices)
            <details hidden data-push-connect>
                <summary class="em-btn primary compact"><flux:icon.plus class="size-4" /> Set up this device</summary>
                <form data-push-register action="{{ route('notifications.devices.store') }}" method="post">
                    @csrf
                    @include('notifications.device-options', ['device' => null])
                    <p>Only enable alerts on a device you trust. Signing out stops alerts on this browser.</p>
                    <button class="em-btn primary">Enable push notifications</button>
                </form>
            </details>
        @elseif ($configured)
            <p>Turn on an eligible inbox topic below and save your preferences first.</p>
        @endif
    </div>
    @if ($devices->isNotEmpty())
        <h3>Connected devices ({{ $devices->count() }})</h3>
        @foreach ($devices as $device)
            @php($valid = $device->version === (int) auth()->user()->moderation_version)
            <article class="push-device">
                <div class="push-row">
                    <div>
                        <strong>{{ $device->name }}</strong>
                        @if ($device->is($current))<span class="em-badge active">This browser</span>@endif
                        <p>
                            @if (!$valid)
                                Access expired. Remove this device and enable it again.
                            @else
                                {{ count(array_intersect($device->topics, array_keys($choices))) }} active topics ·
                                {{ $device->last_sent_at ? 'Last sent '.$device->last_sent_at->diffForHumans() : 'Added '.$device->created_at->diffForHumans() }}
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($valid && $configured)
                            <form method="post" action="{{ route('notifications.devices.test', $device) }}">
                                @csrf
                                <button class="em-btn compact"><flux:icon.paper-airplane class="size-4" /> Send test</button>
                            </form>
                        @endif
                        <form data-confirm="Stop sending push notifications to {{ $device->name }}?" method="post"
                            action="{{ route('notifications.devices.destroy', $device) }}">
                            @csrf @method('DELETE')
                            <button class="em-btn danger compact"><flux:icon.trash class="size-4" /> Remove</button>
                        </form>
                    </div>
                </div>
                @if ($valid && $choices)
                    <details>
                        <summary>Edit device and topics</summary>
                        <form method="post" action="{{ route('notifications.devices.update', $device) }}">
                            @csrf @method('PATCH')
                            @include('notifications.device-options')
                            <button class="em-btn primary compact">Save device</button>
                        </form>
                    </details>
                @endif
            </article>
        @endforeach
        <x-admin.confirm-action />
    @endif
</section>
<x-board.toasts templates-only />
