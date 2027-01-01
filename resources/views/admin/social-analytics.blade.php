<x-employer.layout title="Social sign-in analytics">
    <div class="analytics platform-analytics revenue subscription-report">
        @include('admin.analytics-header', ['heading' => 'Social sign-in analytics'])

        <dl class="analytics-metrics">
            @foreach ([
                ['users', 'Connected members', $members->linked, 'Each member counted once'],
                ['link', 'Connected accounts', array_sum($connections), 'Across all three providers'],
                ['key', 'Without a password', $members->passwordless, 'Connected members'],
                ['user-group', 'Multiple providers', $members->multiple, 'Members with two or more'],
            ] as [$icon, $label, $value, $context])
                <div class="revenue-total">
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ number_format($value) }}</strong></dd>
                    <dd><small>Now · {{ $context }}</small></dd>
                </div>
            @endforeach
        </dl>

        <section class="portal-section mb-[22px]">
            <header class="portal-section-title"><h2><flux:icon.user-group class="size-5"/> Adoption by role</h2></header>
            <dl class="grid gap-5 p-5 md:grid-cols-2">
                @foreach ($adoption as $role => $counts)
                    @php($percent = $counts->total ? 100 * $counts->linked / $counts->total : null)
                    <div>
                        <dt class="flex justify-between gap-3 font-semibold">
                            {{ ucfirst($role) }}s
                            <span>{{ $percent === null ? '—' : number_format($percent, 1).'%' }}</span>
                        </dt>
                        <dd>
                            <progress class="my-2 block h-2 w-full accent-[var(--action)]" aria-label="{{ ucfirst($role) }} adoption" value="{{ $counts->linked }}" max="{{ max(1, $counts->total) }}"></progress>
                            <span class="text-sm">{{ number_format($counts->linked) }} of {{ number_format($counts->total) }} active, verified {{ $role }}s connected</span>
                        </dd>
                    </div>
                @endforeach
            </dl>
            <p class="subscription-note">Each member counts once per role, regardless of how many providers they have connected. This snapshot is independent of the reporting period.</p>
        </section>

        @include('admin.analytics-trends', ['section' => 'social', 'icon' => 'chart-bar', 'heading' => 'Social activity'])
        <p class="analytics-notes">Tracking began {{ $tracking->format('M j, Y') }} UTC. Earlier days have no recorded activity. Sign-ins count completed logins, including those with two-factor authentication.</p>

        <section class="portal-section mt-[22px]">
            <header class="portal-section-title">
                <h2><flux:icon.key class="size-5"/> Activity by provider</h2>
                @can('settings.manage')
                    <a href="{{ route('admin.platform.social') }}">Manage providers <flux:icon.arrow-right class="size-4"/></a>
                @endcan
            </header>
            <table aria-label="Social activity by provider">
                <thead>
                    <tr><th scope="col">Provider</th>@foreach ($series as $metric)<th scope="col">{{ $metric['label'] }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @foreach ($providers as $key => $row)
                        <tr>
                            <th scope="row">{{ $row['label'] }} <small class="block font-normal">{{ number_format($connections[$key] ?? 0) }} connected now</small></th>
                            @foreach ($series as $field => $metric)
                                <td data-label="{{ $metric['label'] }}">{{ number_format($row[$field]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="subscription-note">Registrations include passwordless signups. New links count connections made from Account security by existing members. Current counts include retained connections to paused providers.</p>
        </section>
    </div>
</x-employer.layout>
