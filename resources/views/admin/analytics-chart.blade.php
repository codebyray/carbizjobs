<div class="platform-chart">
    <div class="chart-legend" aria-live="polite">
        <span><i class="chart-key direct"></i>{{ $split ? 'Direct' : 'Selected period' }} <strong x-text="values[0].toLocaleString()"></strong></span>
        <span><i class="chart-key {{ $split ? 'imported' : 'previous' }}"></i>{{ $split ? 'Imported' : 'Prior period' }} <strong x-text="values[1].toLocaleString()"></strong></span>
    </div>
    <div class="activity-plot" @mouseleave="point = null">
        @foreach ([4, 3, 2, 1, 0] as $tick)
            <div class="activity-gridline" style="bottom: {{ $tick * 25 }}%"><span x-text="tick({{ $tick }})"></span></div>
        @endforeach
        <div class="activity-bars {{ $split ? 'stacked' : 'paired' }}">
            <template x-for="(pair, i) in metric.points" :key="i">
                <span @mouseenter="point = i" @click="point = i" :class="{ current: point === i }">
                    <i :style="{ height: (100 * pair[0] / ceiling) + '%' }"></i>
                    <i :style="{ height: (100 * pair[1] / ceiling) + '%' }"></i>
                </span>
            </template>
        </div>
        <p class="activity-empty" x-cloak x-show="empty" @unless(isset($emptyMessage)) x-text="'No ' + metric.label.toLowerCase() + ' in this period'" @endunless>{{ $emptyMessage ?? '' }}</p>
        <input class="sr-only" type="range" min="0" max="{{ $days - 1 }}" value="{{ $days - 1 }}"
            :aria-label="'Inspect daily ' + metric.label.toLowerCase()" :aria-valuetext="caption + ' · ' + values.join(', ')"
            @focus="point = Number($el.value)" @input="point = Number($el.value)" @blur="point = null">
        <div class="activity-dates">
            @foreach ([0, (int) ($days / 3), (int) (2 * $days / 3), $days - 1] as $index)
                <span>{{ $dates[$days + $index] }}</span>
            @endforeach
        </div>
    </div>
</div>
