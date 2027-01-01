@php
    use App\Services\RecruitingAnalytics as Analytics;
    $name = $pool ? 'Talent pool results' : 'Results by channel';
    $names = $pool ? $report['poolNames'] : \App\Services\SourcingAttribution::CHANNELS;
    $hasOutcomes = collect($rows)->contains(fn ($row) => $row['applications'] || $row['interviews'] || $row['hires']);
    $showOutcomes = $hasOutcomes && (!$pool || !array_sum(array_column($rows, 'sent')));
@endphp
<section class="portal-section mb-5" x-data="{ outcomes: {{ $showOutcomes ? 'true' : 'false' }} }">
    <header class="portal-section-title flex-wrap gap-3">
        <h2><flux:icon :icon="$pool ? 'user-group' : 'chart-bar'" class="size-5"/> {{ $name }}</h2>
        @if ($rows)
            <div class="recruiting-switch" role="group" aria-label="{{ $name }}">
                <button type="button" :aria-pressed="!outcomes" @click="outcomes = false">Invitations</button>
                <button type="button" :aria-pressed="outcomes" @click="outcomes = true">Outcomes</button>
            </div>
        @endif
    </header>
    @if ($rows)
        @foreach (['invitations' => ['sent' => 'Sent', 'accepted' => 'Accepted', 'converted' => 'Applied'], 'outcomes' => ['applications' => 'Quick Apply', 'interviews' => 'Interviewed', 'hires' => 'Hired']] as $mode => $columns)
            <div x-show="{{ $mode === 'outcomes' ? 'outcomes' : '!outcomes' }}" @if (($mode === 'outcomes') !== $showOutcomes) x-cloak @endif>
                <div class="overflow-x-auto">
                    <table class="recruiting-stages" aria-label="{{ $name }} · {{ $mode }}">
                        <thead>
                            <tr>
                                <th scope="col">{{ $pool ? 'Pool' : 'Source' }}</th>
                                @foreach ($columns as $label)<th scope="col">{{ $label }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse (collect($rows)->filter(fn ($row) => $mode === 'outcomes' ? ($row['applications'] || $row['interviews'] || $row['hires']) : $row['sent'])->sortByDesc($mode === 'outcomes' ? 'applications' : 'sent') as $key => $row)
                                <tr>
                                    <th scope="row" class="wrap-anywhere">
                                        @if ($pool)
                                            <a href="{{ route('employer.pools.index', ['company'=>$company->id, 'pool'=>$key]) }}" class="em-link">{{ $names[$key] }}</a>
                                        @else
                                            {{ $names[$key] }}
                                        @endif
                                    </th>
                                    @foreach ($columns as $metric => $label)
                                        <td>{{ number_format($row[$metric]) }}
                                            @if (in_array($metric, ['accepted','converted'], true))
                                                <span class="recruiting-count">{{ Analytics::rate($row[$metric], $row['sent']) }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><th colspan="4">No {{ $mode }} during this period</th></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="recruiting-caption">
                    @if ($mode === 'invitations')
                        Percentages use all invitations sent in this period. Applied counts linked Quick Apply submissions that are still available.
                    @else
                        Each outcome uses its own date. Completed interviews count once per candidate and position. Hires require confirmation. Applications submitted off-site are unavailable.
                    @endif
                    @if ($pool)
                        Credit goes to the pool where the invitation started. Membership alone earns no credit.
                    @else
                        Earlier invitations without a recorded source appear as unattributed.
                    @endif
                </p>
            </div>
        @endforeach
    @else
        <p class="recruiting-caption">{{ $pool ? 'Invite prospects from a talent pool to track applications and hires from that pool.' : 'No invitations or hiring outcomes during this period.' }}</p>
    @endif
</section>
