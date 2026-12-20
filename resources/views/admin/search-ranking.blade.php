<section class="portal-section" x-data="{ group: '{{ $options[0] }}' }">
    <header class="portal-section-title">
        <h2><flux:icon :icon="$icon" class="size-5"/> {{ $title }}</h2>
        <div class="demand-switch" role="group" aria-label="{{ $title }}">
            @foreach ($options as $option)
                <button type="button" :aria-pressed="group === '{{ $option }}'" @click="group = '{{ $option }}'">{{ $option }}</button>
            @endforeach
        </div>
    </header>
    @foreach ($options as $option)
        <div x-show="group === '{{ $option }}'" @if (!$loop->first) x-cloak @endif>
            @forelse ($rankings[$option] as $row)
                @if ($loop->first)
                    <div class="demand-row demand-head">
                        <span>{{ $option }}</span><span>Searches</span><span>No matches</span><span>Avg. jobs</span>
                    </div>
                @endif
                <div class="demand-row">
                    <div>
                        <strong>{{ $row->label }}</strong>
                        <div class="source-track"><span style="width: {{ 100 * $row->volume / $rankings[$option]->first()->volume }}%"></span></div>
                    </div>
                    <span>{{ number_format($row->volume) }}</span>
                    <span>{{ number_format($row->empty_count) }}</span>
                    <span>{{ number_format($row->result_count / $row->volume, 1) }}</span>
                </div>
            @empty
                <div class="demand-empty">{{ $option }} appear after {{ $minimum }} searches per group.</div>
            @endforelse
        </div>
    @endforeach
</section>
