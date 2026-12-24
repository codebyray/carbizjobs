<x-employer.layout title="Analytics">
    @php
        $live = $inventory['direct'] + $inventory['imported'];
        $share = $live ? 100 * $inventory['direct'] / $live : 0;
        $initial = collect($activity)->first(fn ($item) => $item['total']) ?? $activity['impression'];
    @endphp
    <div class="analytics platform-analytics">
        @include('admin.analytics-header', ['heading' => 'Platform analytics'])
        <div x-data="platformChart(@js($activity), @js($dates), true)">
            <div class="analytics-metrics" role="group" aria-label="Listing activity">
                @foreach ($activity as $key => $metric)
                    <button type="button" aria-controls="activity-trends" aria-pressed="{{ $metric === $initial ? 'true' : 'false' }}"
                            :aria-pressed="selected === '{{ $key }}'" @click="select('{{ $key }}')">
                        <span><flux:icon :icon="$metric['icon']" class="size-5"/> {{ $metric['label'] }}</span>
                        <strong>{{ number_format($metric['total']) }}</strong>
                        <small>@include('admin.analytics-change') vs prior {{ $days }} days</small>
                    </button>
                @endforeach
            </div>
            <div class="analytics-panels">
                <section class="portal-section" id="activity-trends">
                    <header class="portal-section-title">
                        <h2><flux:icon.chart-bar class="size-5"/> <span x-text="metric.label + ' by day'">{{ $initial['label'] }} by day</span></h2>
                        <span class="platform-context" x-text="caption">Period totals</span>
                    </header>
                    @include('admin.analytics-chart', ['split' => true])
                </section>
                <section class="portal-section platform-inventory">
                    <header class="portal-section-title">
                        <h2><flux:icon.briefcase class="size-5"/> Live job board</h2>
                        <span class="platform-now">Now</span>
                    </header>
                    <div class="inventory-content">
                        <div class="inventory-ring" style="--share: {{ $share }}%; @if (!$live) --imported: var(--stroke) @endif">
                            <div><strong>{{ number_format($live) }}</strong>Live jobs</div>
                        </div>
                        <dl>
                            @foreach (['direct' => 'Direct', 'imported' => 'Imported'] as $key => $label)
                                <div>
                                    <dt><i class="chart-key {{ $key }}"></i>{{ $label }}</dt>
                                    <dd><strong>{{ number_format($inventory[$key]) }}</strong> <span>{{ $live ? round(100 * $inventory[$key] / $live, 1).'%' : '—' }}</span></dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                    <div class="inventory-companies">
                        <span><flux:icon.building-office class="size-5"/> Active companies</span>
                        <strong>{{ number_format($inventory['companies']) }}</strong>
                    </div>
                </section>
            </div>
        </div>
        @foreach (['growth' => ['Registrations and listings', 'arrow-trending-up', $growth], 'alerts' => ['Job alerts', 'bell', $alerts]] as $section => [$heading, $icon, $series])
            <section class="portal-section" x-data="platformChart(@js($series), @js($dates), false)">
                <header class="portal-section-title">
                    <h2><flux:icon :icon="$icon" class="size-5"/> {{ $heading }}</h2>
                    <span class="platform-context" x-text="caption">Period totals</span>
                </header>
                <div class="platform-growth">
                    <div role="group" aria-label="{{ $heading }} metrics" class="growth-choices">
                        @foreach ($series as $key => $metric)
                            <button type="button" aria-controls="{{ $section }}-trends" :aria-pressed="selected === '{{ $key }}'" @click="select('{{ $key }}')">
                                <span><flux:icon :icon="$metric['icon']" class="size-4"/> {{ $metric['label'] }}</span>
                                <strong>{{ number_format($metric['total']) }}</strong>
                                <small>@include('admin.analytics-change')</small>
                            </button>
                        @endforeach
                    </div>
                    <div id="{{ $section }}-trends">
                        @include('admin.analytics-chart', ['split' => false])
                    </div>
                </div>
            </section>
        @endforeach
        <details class="analytics-notes">
            <summary>How these numbers are counted</summary>
            <p>Periods include today in UTC. Changes compare totals with the preceding {{ $days }} days. The live board always shows current inventory after visibility and duplicate checks. Active companies include approved employers without a live job.</p>
            <p>Signups use account creation dates and current roles. Staff accounts and demo data are excluded. Direct publications include approved renewals. New imports count a stored job once when it first arrives, regardless of its original posting date.</p>
            <p>Impressions and detail views count once per job and browser session each UTC day. A save counts when a bookmark is added. Outbound clicks include repeat visits to job details and application links. Applications completed off-site are unknown.</p>
            <p>Job alerts include saved searches and employer follows. Emails count when the mailer accepts them. Inbox notices count separately. Each job link counts once per email. Quick Apply counts when the recipient submits for that opening in the same browser session within seven days of a click. Each event uses its own date. Test emails are excluded.</p>
            <p>Imported activity covers stored partner jobs. Live searches are excluded. Only clicks and remaining saves were available before imported tracking began. Older direct data may omit impressions and repeat views. Provider cleanup can remove past imported activity.</p>
        </details>
    </div>
</x-employer.layout>
