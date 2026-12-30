<x-employer.layout title="Launch readiness">
    <div class="analytics platform-analytics health">
        <div class="em-heading">
            <div>
                <h1>Launch readiness</h1>
                <p>{{ app()->isProduction() ? 'Production' : 'Preview against production requirements' }} · {{ now('UTC')->format('M j, Y · H:i') }} UTC</p>
            </div>
            <div class="em-row">
                <a class="em-btn" href="{{ route('admin.analytics.launch') }}"><flux:icon.chart-bar class="size-4"/> Launch analytics</a>
                <a class="em-btn" href="{{ route('admin.analytics.health') }}"><flux:icon.signal class="size-4"/> Platform health</a>
                <a class="em-btn primary" href="{{ route('admin.launch') }}"><flux:icon.arrow-path class="size-4"/> Refresh checks</a>
            </div>
        </div>

        <div class="health-checks">
            @foreach (['blocked' => ['Launch blockers', 'failed', 'Resolve these before opening the site.'], 'review' => ['Review', '', 'Check content and search coverage.'], 'passed' => ['Passed', 'good', 'Automated checks that passed on this host.']] as $key => [$label, $color, $description])
                <section class="portal-section">
                    <div><h2>{{ $label }}</h2><span class="health-status {{ $counts[$key] ? $color : 'neutral' }}">{{ $counts[$key] }}</span></div>
                    <p>{{ $description }}</p>
                </section>
            @endforeach
        </div>

        @if ($controls)
            <section class="portal-section health-trends">
                <header class="portal-section-title">
                    <h2><flux:icon.adjustments-horizontal class="size-5"/> Soft launch controls</h2>
                    <a href="{{ route('admin.platform.edit') }}">Platform settings <flux:icon.arrow-right class="size-4"/></a>
                </header>
                <div class="grid gap-x-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($controls as $label => $enabled)
                        <div class="flex items-center justify-between gap-2 px-5 py-3">
                            <strong>{{ $label }}</strong>
                            <span @class(['health-status', 'good' => $enabled, 'neutral' => ! $enabled])>{{ $enabled ? 'On' : 'Off' }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="health-columns">
            @foreach ([['Deployment', 'Background services'], ['Public information', 'Job board']] as $groups)
                <div class="grid min-w-0 gap-4">
                    @foreach ($groups as $group)
                        @php($rows = collect($checks)->where('group', $group)->sortBy('status'))
                        @continue($rows->isEmpty())
                        <section class="portal-section">
                            <header class="portal-section-title">
                                <h2>{{ $group }}</h2>
                                <span class="platform-context">{{ $rows->where('status', 'passed')->count() }} of {{ $rows->count() }} passed</span>
                            </header>
                            @foreach ($rows as $id => $row)
                                <div class="health-line">
                                    <div>
                                        @if (str_starts_with($id, 'policy.') && Route::has('info.'.substr($id, 7)))
                                            <a href="{{ route('info.'.substr($id, 7)) }}" target="_blank" rel="noopener">{{ $row['label'] }} <flux:icon.arrow-up-right class="size-4"/></a>
                                        @else
                                            <strong>{{ $row['label'] }}</strong>
                                        @endif
                                        @if ($row['action'])<p>{{ $row['action'] }}</p>@endif
                                    </div>
                                    <span @class(['health-status', 'good' => $row['status'] === 'passed', 'failed' => $row['status'] === 'blocked'])>{{ ucfirst($row['status']) }}</span>
                                </div>
                            @endforeach
                        </section>
                    @endforeach
                </div>
            @endforeach
        </div>

        <section class="portal-section health-trends">
            <header class="portal-section-title"><h2><flux:icon.clipboard-document-check class="size-5"/> Before opening registration</h2></header>
            @foreach ([
                'Confirm each host' => 'Check HTTPS, sign-in, administrator permissions and the public sitemap on the deployed domains.',
                'Verify delivery' => 'Confirm worker check-ins in Platform health. Test password resets, job alerts and support replies with a controlled mailbox.',
                'Test a real opening' => 'Review a listing on mobile, check its structured data and verify the application destination.',
                'Confirm recovery' => 'Record the backup, restore test and rollback owner. Verify hosted checkout and webhook delivery before enabling payments.',
            ] as $label => $action)
                <div class="health-line"><div><strong>{{ $label }}</strong><p>{{ $action }}</p></div><span class="health-status neutral">Manual</span></div>
            @endforeach
        </section>
    </div>
</x-employer.layout>
