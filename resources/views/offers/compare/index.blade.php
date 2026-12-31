@php
    use App\Models\OfferComparisonItem;
    use App\Services\OfferComparison;

    $editable = auth()->user()->can('applications.own.update');
    $space = $options->count() < OfferComparisonItem::LIMIT;
@endphp
<x-employer.layout title="Compare offers">
    <div class="oc">
        <a class="em-link text-sm" href="{{ route('offers.index') }}">← Job offers</a>
        <div class="em-heading">
            <div>
                <h1>Compare offers</h1>
                <p>Compare pay, benefits and time on the road for up to three jobs.</p>
            </div>
            <span class="oc-private"><flux:icon.lock-closed class="size-4"/> Only you can see this</span>
        </div>
        @if ($editable && $space)
            <section class="em-card oc-add">
                @if ($available->isNotEmpty())
                    <form method="post" class="em-fields" action="{{ route('offers.compare.letter') }}">
                        @csrf
                        <label>Received offers
                            <select name="offer_id" required>
                                @foreach ($available as $offer)
                                    @php $terms = $offer->terms; @endphp
                                    <option value="{{ $offer->id }}">{{ $terms['title'] }} · {{ $terms['company'] }} · v{{ $offer->revision }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="em-btn primary"><flux:icon.plus class="size-4"/> Add offer</button>
                    </form>
                @else
                    <div>
                        <strong>{{ $options->isEmpty() ? 'Start with your current job or an outside offer' : 'Add another option' }}</strong>
                        <p>Pending and accepted letters appear here when available.</p>
                    </div>
                @endif
                <a @class(['em-btn', 'primary' => $available->isEmpty()]) href="{{ route('offers.compare.create') }}">
                    <flux:icon.plus class="size-4"/> Add outside job
                </a>
            </section>
        @endif
        @if ($options->isEmpty())
            <section class="em-card em-empty">
                <flux:icon.scale class="size-8"/>
                <h2>Your private comparison</h2>
                <p>Compare hourly and flat-rate work, estimate commission or weigh a salary against a longer drive.</p>
                <p>Adding an offer won’t contact an employer or change your response.</p>
            </section>
        @else
            <section class="oc-results" x-data>
                <div class="oc-caption">
                    <div class="em-row">
                        <h2>Side by side</h2>
                        <span class="em-badge draft">{{ $options->count() }} of {{ OfferComparisonItem::LIMIT }}</span>
                    </div>
                    @if (!$space)<p>Remove an option to add another.</p>@endif
                    @if ($options->count() > 1)
                        <div class="oc-jump">
                            @foreach ($options as $index => $option)
                                <button type="button" class="em-btn compact" aria-label="Show option {{ $loop->iteration }}"
                                    @click="$refs.board.scrollLeft = {{ $index }} * $refs.column.offsetWidth">{{ $loop->iteration }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="em-card oc-scroll" x-ref="board" tabindex="0" role="region" aria-label="Offer comparison">
                    <table class="oc-table oc-count-{{ $options->count() }}">
                        <caption class="sr-only">Private comparison of job offers in US dollars</caption>
                        <thead>
                            <tr>
                                <th scope="col"><flux:icon.scale class="size-6"/><span>Offer details</span></th>
                                @foreach ($options as $option)
                                    @php $item = $option['item']; @endphp
                                    <th scope="col" @if ($loop->first) x-ref="column" @endif>
                                        @if ($option['unavailable'])
                                            <strong>Offer unavailable</strong>
                                            <p>Check Job offers for a newer version.</p>
                                        @else
                                            @php
                                                $fields = $option['fields'];
                                                $letter = $option['letter'];
                                            @endphp
                                            <div class="oc-source">
                                                @if ($letter)
                                                    <a class="em-link" href="{{ route('offers.show', $letter) }}">Letter v{{ $letter->revision }} →</a>
                                                    @include('offers.status', ['state' => $letter->state()])
                                                @else
                                                    <span class="em-badge draft">Outside job</span>
                                                @endif
                                            </div>
                                            <strong>{{ $fields['company'] }}</strong>
                                            <p>{{ $fields['title'] }}</p>
                                        @endif
                                        @if ($editable)
                                            <div class="oc-actions">
                                                @unless ($option['unavailable'])
                                                    <a class="em-btn compact primary" href="{{ route('offers.compare.edit', $item) }}">
                                                        <flux:icon.pencil-square class="size-4"/> Edit estimates
                                                    </a>
                                                @endunless
                                                <form method="post" action="{{ route('offers.compare.destroy', $item) }}"
                                                      data-confirm="Remove option {{ $loop->iteration }} and delete its private estimates and notes? Any original offer letter stays unchanged.">
                                                    @csrf @method('DELETE')
                                                    <input type="hidden" name="revision" value="{{ $item->revision }}">
                                                    <button class="em-btn compact danger" aria-label="Remove option {{ $loop->iteration }}"><flux:icon.trash class="size-4"/><span class="sr-only">Remove option</span></button>
                                                </form>
                                            </div>
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (OfferComparison::rows($options) as $label => $cells)
                                <tr @class(['oc-total' => $label === 'Annual value', 'oc-break' => in_array($label, ['Pay plan', 'Schedule', 'Benefits', 'Round trips', 'Respond by'], true)])>
                                    <th scope="row">{{ $label }}</th>
                                    @foreach ($cells as $cell)
                                        <td>
                                            @if ($label === 'Annual value' && !$options[$loop->index]['unavailable'] && $cell === null)
                                                <span class="oc-missing">{{ $options[$loop->index]['fields']['basis'] === 'flat_rate' ? 'Enter flagged hours' : 'Enter commission' }}</span>
                                            @else
                                                <span class="oc-text">{{ $cell ?? '—' }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="em-card oc-guide">
                <flux:icon.calculator class="size-6"/>
                <div>
                    <h2>How to read the estimates</h2>
                    <p>Annual value adds your estimated benefits to gross pay, then subtracts job expenses and commuting costs. Value per hour divides that amount by work and commute hours combined.</p>
                    <p>Estimates start at 40 clock hours and 52 weeks with no added costs or benefits. Edit each option to match your schedule. Flat rate uses the higher of flagged and guaranteed hours. Taxes and overtime premiums are excluded.</p>
                    <p>Only the original letter lets you respond to an employer. Comparing or removing a job here won’t change your decision.</p>
                </div>
            </section>
        @endif
    </div>
</x-employer.layout>
