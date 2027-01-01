@php
    $modes = \App\Models\PlatformSetting::registrationModes();
    $role = match (true) {
        request()->routeIs('employers', 'pricing') => 'employer',
        request()->routeIs('for-candidates') => 'candidate',
        default => null,
    };
    $params = $role ? ['role' => $role] : [];
@endphp
@if ($role ? $modes[$role] === 'invite' : in_array('invite', $modes, true))
    <a {{ $attributes }} href="{{ route('early-access', $params) }}">Join the waitlist</a>
@endif
@if ($role ? $modes[$role] === 'open' : in_array('open', $modes, true))
    <a {{ $attributes }} href="{{ route('register', $params) }}">Create free account</a>
@endif
