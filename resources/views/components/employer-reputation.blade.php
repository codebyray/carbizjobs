@props(['summary'])
@php
    $overall = $summary['categories']['overall'];
    $minimum = \App\Models\EmployerReputation::MINIMUM;
@endphp
<div class="hiring-reputation">
    <h2>Candidate hiring ratings</h2>
    <div class="rating-overview">
        <div>
            <div class="rating-average">
                <flux:icon.star variant="solid" class="size-7 text-amber-500"/>
                <strong>{{ number_format($overall['average'], 1) }}</strong> / 5
            </div>
            <p>{{ number_format($overall['count']) }} candidates</p>
        </div>
        <div role="group" aria-label="Overall rating distribution">
            @foreach (range(5, 1) as $rating)
                @php($count = $summary['distribution'][$rating])
                <div class="rating-bar">
                    <span>{{ $rating }} {{ $rating === 1 ? 'star' : 'stars' }}</span>
                    <span class="rating-track"><span style="width: {{ 100 * $count / $overall['count'] }}%"></span></span>
                    <strong>{{ number_format($count) }}</strong>
                </div>
            @endforeach
        </div>
    </div>
    <dl class="rating-categories">
        @foreach (\App\Services\HiringFeedback::RATINGS as $key => [$label])
            @continue($key === 'overall')
            <div>
                <dt>{{ $label }}</dt>
                <dd>
                    @isset($summary['categories'][$key])
                        @php($category = $summary['categories'][$key])
                        <strong>{{ number_format($category['average'], 1) }}/5</strong> · {{ number_format($category['count']) }} ratings
                    @else
                        Not enough ratings
                    @endisset
                </dd>
            </div>
        @endforeach
    </dl>
    @if (count($summary['history']) > 1)
        <details>
            <summary>Overall rating history</summary>
            <p>Each group includes {{ $minimum }} different candidates. The latest six groups appear in order, oldest first.</p>
            @foreach ($summary['history'] as $point)
                <div class="rating-bar">
                    <span>
                        <b>Group {{ (int) ($overall['count'] / $minimum) - $loop->remaining }}</b><br>
                        {{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $point['from'])->format('M Y') }}
                        @if ($point['from'] !== $point['to'])
                            – {{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $point['to'])->format('M Y') }}
                        @endif
                    </span>
                    <span class="rating-track"><span style="width: {{ $point['average'] * 20 }}%"></span></span>
                    <strong>{{ number_format($point['average'], 1) }}/5</strong>
                </div>
            @endforeach
        </details>
    @endif
    @isset($summary['response'])
        <div class="hiring-reply">
            <strong><flux:icon.chat-bubble-left-right class="size-5"/> Employer response</strong>
            <p>{{ $summary['response']['body'] }}</p>
            <small>Published {{ \Carbon\CarbonImmutable::parse($summary['response']['date'])->format('M j, Y') }} · Responding to {{ number_format($summary['response']['count']) }} ratings</small>
        </div>
    @endisset
    <p class="rating-note">These ratings describe the hiring process. We confirm each candidate’s hiring interaction. Only candidates who opt in count, once per company. Each score updates in groups of {{ $minimum }} after staff review.</p>
</div>
