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
                    <small>@include('admin.analytics-change', ['reverse' => $metric['reverse'] ?? $reverse ?? false])</small>
                </button>
            @endforeach
        </div>
        <div id="{{ $section }}-trends">
            @include('admin.analytics-chart', ['split' => false])
        </div>
    </div>
</section>
