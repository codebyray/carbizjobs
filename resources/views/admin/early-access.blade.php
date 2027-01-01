@php
    use App\Models\PlatformSetting;
    $modes = ['invite' => 'Invite only', 'open' => 'Open', 'paused' => 'Paused'];
@endphp
<x-employer.layout title="Early access">
    <div class="em-heading">
        <div>
            <h1>Early access</h1>
            <p>Review requests and invite people to join Car Business Jobs.</p>
        </div>
        @can('settings.manage')
            <a class="em-btn" href="{{ route('admin.platform.edit') }}#registration"><flux:icon.adjustments-horizontal class="size-4"/> Platform settings</a>
        @endcan
    </div>
    <div class="portal-metrics">
        <x-portal.metric icon="clock" label="Waiting for review" :value="$pending" tone="amber" :href="route('admin.early-access.index', ['status' => 'pending'])"/>
        <x-portal.metric icon="envelope" label="Active invitations" :value="$active" :href="route('admin.early-access.index', ['status' => 'invited'])"/>
        <x-portal.metric icon="users" label="Invited signups" :value="$registrations" tone="green" :href="route('admin.early-access.index')"/>
        <x-portal.metric icon="calendar" label="Expired links" :value="$expired" tone="purple" :href="route('admin.early-access.index', ['status' => 'expired'])"/>
    </div>

    <div class="grid min-w-0 gap-5">
        @if (session('invitation_link'))
            <section class="portal-section em-fields" x-data="{ copied: false }">
                <label>Copy this private group link now. It won’t be shown again.
                    <input readonly x-ref="url" @click="$el.select()" value="{{ session('invitation_link') }}">
                </label>
                <button class="em-btn primary" type="button" @click="$refs.url.select(); navigator.clipboard?.writeText($refs.url.value).then(() => copied = true).catch(() => copied = false)">
                    <flux:icon.clipboard class="size-4"/> <span aria-live="polite" x-text="copied ? 'Copied' : 'Copy link'">Copy link</span>
                </button>
            </section>
        @endif

        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.envelope class="size-5"/> New invitation</h2>
            </header>
            <form class="em-fields" action="{{ route('admin.early-access.store') }}" method="POST"
                x-data="{ group: @js(old('type') === 'link'), address: '' }"
                data-confirm="Issue this invitation?" :data-confirm="group ? 'Anyone with this link can register up to the selected limit.' : 'Send a single-use invitation to ' + address + '?'">
                @csrf
                <fieldset class="flex flex-wrap gap-x-6 gap-y-3">
                    <legend class="sr-only">Delivery method</legend>
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" class="!m-0 !size-4 !cursor-pointer" name="type" value="email" @checked(old('type') !== 'link') @change="group = false"> Email invitation</label>
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" class="!m-0 !size-4 !cursor-pointer" name="type" value="link" @checked(old('type') === 'link') @change="group = true"> Group link</label>
                </fieldset>
                <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[1fr_1.4fr_0.65fr_auto]">
                    <label>Account type
                        <select name="role" required>
                            @foreach ($roles as $role)
                                @php $mode = PlatformSetting::registrationMode($role); @endphp
                                <option value="{{ $role }}" @selected(old('role') === $role) @disabled($mode === 'paused')>{{ ucfirst($role) }} · {{ $modes[$mode] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label x-show="!group">Email address
                        <input type="email" x-model.fill="address" :disabled="group" name="email" maxlength="255" required value="{{ old('email') }}" placeholder="name@example.com">
                    </label>
                    <label x-show="group" x-cloak>Maximum signups
                        <input type="number" :disabled="!group" name="max_uses" min="1" max="100" required value="{{ old('max_uses', 10) }}">
                    </label>
                    <label>Valid for (days)
                        <input type="number" name="days" min="1" max="30" required value="{{ old('days', 7) }}">
                    </label>
                    <button class="em-btn primary" type="submit" @disabled(! PlatformSetting::option('candidate_registration') && ! PlatformSetting::option('employer_registration'))>
                        <flux:icon.plus class="size-4"/> <span x-text="group ? 'Create link' : 'Send invitation'">Send invitation</span>
                    </button>
                </div>
                <p class="text-sm">Open registration allows anyone to sign up. Choose invite only in platform settings to start a waitlist.</p>
            </form>
        </section>

        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.users class="size-5"/> Waitlist &amp; invitations</h2>
                <span class="platform-context">{{ number_format($invitations->total()) }} {{ Str::plural('entry', $invitations->total()) }}</span>
            </header>
            <form class="portal-filter" method="GET" role="search" action="{{ route('admin.early-access.index') }}">
                <label><flux:icon.magnifying-glass class="size-5"/>
                    <input type="search" aria-label="Email or invitation number" name="q" placeholder="Email or #ID" maxlength="255" value="{{ $filters['q'] ?? '' }}">
                </label>
                <select name="role" aria-label="Filter by role">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ ucfirst($role) }}</option>
                    @endforeach
                </select>
                <select name="status" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <button class="em-btn primary">Filter</button>
                @if (array_filter($filters))
                    <a class="em-link" href="{{ route('admin.early-access.index') }}">Clear</a>
                @endif
            </form>
            @forelse ($invitations as $entry)
                @php
                    $state = $entry->state();
                    $actions = match ($state) {
                        'pending' => ['approve' => 'Approve & invite', 'decline' => 'Decline'],
                        'invited' => ['resend' => 'Resend', 'revoke' => 'Revoke'],
                        'expired', 'revoked', 'declined' => ['resend' => 'Reissue'],
                        default => [],
                    };
                @endphp
                <article class="flex flex-wrap items-center justify-between gap-4 border-t border-[var(--line)] p-5">
                    <div class="min-w-0 flex-1 basis-60">
                        <strong>{{ $entry->email ?? 'Group link' }}</strong>
                        <p class="mt-1 text-sm">#{{ $entry->id }} · {{ ucfirst($entry->role) }} · {{ $entry->created_at->format('M j, Y') }}</p>
                    </div>
                    <div class="basis-56 text-sm">
                        <span @class(['em-status', 'active' => in_array($state, ['invited', 'accepted']), 'pending' => $state === 'pending'])>{{ ucfirst($state) }}</span>
                        @if ($entry->invited_at)
                            <span class="ms-1">{{ $entry->uses }} / {{ $entry->max_uses }} used</span>
                        @endif
                        @if (in_array($state, ['invited', 'expired']))
                            <p class="mt-1">{{ $state === 'expired' ? 'Expired' : 'Expires' }} {{ $entry->expires_at->utc()->format('M j, Y · H:i') }} UTC</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @can('prospects.manage')
                            @if ($entry->role === 'employer' && $entry->email)
                                @if ($prospectIds->has($entry->email))
                                    <a class="em-btn" href="{{ route('admin.prospects.show', $prospectIds[$entry->email]) }}">View prospect</a>
                                @elseif ($state === 'pending')
                                    <a class="em-btn" href="{{ route('admin.prospects.index', ['waitlist' => $entry->id]) }}">Add prospect</a>
                                @endif
                            @endif
                        @endcan
                        @foreach ($actions as $action => $label)
                            @continue($action === 'resend' && ! $entry->email)
                            @php $sending = in_array($action, ['approve', 'resend']); @endphp
                            <form method="POST" action="{{ route('admin.early-access.update', [$entry, $action]) }}"
                                data-confirm="{{ $entry->email ?? 'Group link #'.$entry->id }} · {{ ucfirst($entry->role) }}. {{ $sending ? 'Send a new single-use link valid for 7 days. Any previous link will stop working.' : ($action === 'revoke' ? 'This link will stop working immediately.' : 'No email will be sent.') }}">
                                @csrf
                                @method('PATCH')
                                <button @class(['em-btn', 'primary' => $sending, 'danger' => ! $sending]) @disabled($sending && PlatformSetting::registrationMode($entry->role) === 'paused')>{{ $label }}</button>
                            </form>
                        @endforeach
                    </div>
                </article>
            @empty
                <div class="em-empty">
                    <flux:icon.envelope/>
                    <h2>No matching invitations</h2>
                    <p>New requests appear here for review.</p>
                </div>
            @endforelse
        </section>
        {{ $invitations->links() }}
    </div>
</x-employer.layout>
