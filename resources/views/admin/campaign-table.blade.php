<table aria-label="{{ $column }} performance">
    <thead>
        <tr>
            <th scope="col">{{ $column }}</th>
            @foreach ($metrics as $label)
                <th scope="col">{{ $label }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $key => $row)
            <tr>
                <th scope="row">
                    @if (! isset($row['item']))
                        {{ $key }}
                    @elseif ($campaign)
                        @php($link = $row['item'])
                        {{ $link->source }} / {{ $link->medium }}
                        <small class="block font-normal">{{ $destinations[$link->destination] ?? 'Page disabled' }} @if ($link->content !== '') · Content {{ $link->content }} @endif @if ($link->term !== '') · Term {{ $link->term }} @endif</small>
                        <div class="mt-2 grid max-w-56 gap-2" x-data="{ result: '' }">
                            <input class="w-full min-w-0 rounded-md border border-[var(--stroke)] p-2 text-xs font-normal" readonly x-ref="url" @click="$el.select()" aria-label="Campaign link {{ $loop->iteration }}" value="{{ $link->url() }}">
                            @if ($campaign->active && isset($destinations[$link->destination]))
                                <button type="button" class="em-btn justify-self-start" @click="result = ''; $refs.url.select(); $nextTick(async () => { try { await navigator.clipboard.writeText($refs.url.value); result = 'copied' } catch { result = 'manual' } })">
                                    <flux:icon.clipboard class="size-4"/> Copy link
                                </button>
                                <template x-if="result === 'copied'"><x-portal-toast message="Campaign link copied."/></template>
                                <template x-if="result === 'manual'"><x-portal-toast :error="true" message="Use your device’s Copy command on the selected link."/></template>
                            @endif
                        </div>
                    @else
                        <a class="em-link" href="{{ route('admin.analytics.campaigns', ['days' => $days, 'campaign' => $row['item']->id]) }}">{{ $row['item']->name }} →</a>
                        <small class="block font-normal">{{ $row['item']->active ? 'Active' : 'Paused' }} · {{ $row['item']->slug }}</small>
                    @endif
                </th>
                @foreach ($metrics as $metric => $label)
                    <td data-label="{{ $label }}">
                        {{ number_format($row[$metric]) }}
                        @if ($metric === 'signups')
                            <small class="block">{{ $display($row['rate'], 'rate') }}</small>
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
