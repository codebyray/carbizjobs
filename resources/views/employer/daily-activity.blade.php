@foreach ($metrics as $key => [$label])
    @php
        $max = max(array_column($series, $key));
        $ceiling = max(4, ceil($max / 4) * 4);
    @endphp
    <div x-show="metric === '{{ $key }}'" @if ($initial !== $key) x-cloak @endif>
        <header class="portal-section-title">
            <h2><flux:icon.chart-bar class="size-5"/> {{ $label }} by day</h2>
            <output class="activity-readout" aria-live="polite">
                <span x-text="days[point].label + ' · ' + days[point].value.toLocaleString()"
                    x-data="{ days: @js(collect($series)->map(fn ($item) => ['label' => $item['label'], 'value' => $item[$key]])) }">{{ $series[$days - 1]['label'] }} · {{ $series[$days - 1][$key] }}</span>
            </output>
        </header>
        <div class="activity-plot">
            @foreach ([4, 3, 2, 1, 0] as $tick)
                <div class="activity-gridline" style="bottom: {{ $tick * 25 }}%"><span>{{ number_format($tick * $ceiling / 4) }}</span></div>
            @endforeach
            <div class="activity-bars">
                @foreach ($series as $i => $item)
                    <span @mouseenter="point = {{ $i }}" @click="point = {{ $i }}" :class="{ current: point === {{ $i }} }"
                        title="{{ $item['label'] }} · {{ number_format($item[$key]) }}">
                        <i style="height: {{ $item[$key] / $ceiling * 100 }}%"></i>
                    </span>
                @endforeach
            </div>
            @if (!$max)<p class="activity-empty">No {{ strtolower($label) }} in this period</p>@endif
            <input type="range" class="sr-only" min="0" max="{{ $days - 1 }}" x-model.number="point" aria-label="Inspect {{ strtolower($label) }} by day">
            <div class="activity-dates">
                @foreach ([0, (int) ($days / 3), (int) (2 * $days / 3), $days - 1] as $index)
                    <span>{{ $series[$index]['label'] }}</span>
                @endforeach
            </div>
        </div>
    </div>
@endforeach
