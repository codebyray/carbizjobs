<x-employer.layout title="Compare applicants">
    <div class="em-heading">
        <div>
            <h1>Compare applicants</h1>
            @if ($listing)
                <p>{{ $listing->title }} · {{ $listing->employer->name }} · Job #{{ $listing->id }}</p>
            @endif
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.applicants.index', ['listing' => $listing?->id]) }}"><flux:icon.inbox class="size-4"/> Applicants</a>
            <a class="em-btn" href="{{ route('employer.pipeline.index', ['listing' => $listing?->id]) }}"><flux:icon.view-columns class="size-4"/> Recruiting pipeline</a>
        </div>
    </div>
    @php($finalistLinks = \App\Models\Finalist::links(auth()->user(), $items->map(fn ($person) => [$listing->id, $person['candidate']])))
    <form id="comparison-update" method="POST" action="{{ route('employer.applicants.compare.update') }}">@csrf</form>
    <div x-data="{ differences: false }">
        @if (!$sections)
            <div class="em-card em-empty">
                <flux:icon.scale class="size-8"/>
                <h2>Choose at least two people</h2>
                <p>Select up to four people for the same job in Applicants or Recruiting pipeline. Unavailable records drop out automatically.</p>
                @if ($items->isNotEmpty())
                    <button form="comparison-update" name="clear" value="1" class="em-btn compact">Clear {{ $items->first()['name'] }}</button>
                @endif
            </div>
        @else
            <div class="em-row compare-options mb-4">
                <label class="em-check"><input type="checkbox" x-model="differences"> Differences only</label>
                <p class="em-main text-sm">Blue bars mark differences. Missing information is never scored.</p>
                <button form="comparison-update" class="em-btn compact" name="clear" value="1">Clear comparison</button>
            </div>
            @if (isset($sections['Required qualifications']) || isset($sections['Preferred qualifications']))
                <p class="mb-4 text-sm">These are the current job qualifications. Unknown means no answer is available. Profile matches are unconfirmed. Only a shared ASE badge indicates document review.</p>
            @endif
            @if ($items->count() > 2)
                <p class="mb-2 text-sm md:hidden">Swipe across the table to see more people.</p>
            @endif
            <div class="em-card applicant-table" role="region" aria-label="Side-by-side applicant comparison" tabindex="0">
                <table style="--people: {{ $items->count() }}">
                    <thead>
                        <tr>
                            <th scope="col">{{ $items->count() }} people</th>
                            @foreach ($items as $key => $person)
                                <th scope="col">
                                    <div class="flex justify-between items-start gap-2">
                                        <a class="em-link" href="{{ $person['url'] }}">{{ $person['name'] }}</a>
                                        <button form="comparison-update" class="compare-remove" name="remove" value="{{ $key }}" aria-label="Remove {{ $person['name'] }} from comparison">
                                            <flux:icon.x-mark class="size-4"/>
                                        </button>
                                    </div>
                                    @include('employer.finalists.add', [
                                        'position' => $listing->id, 'personId' => $person['candidate'], 'personName' => $person['name'],
                                        'target' => explode('-', $key),
                                        'canNominate' => $listing->employer->user_id === auth()->id() && !$person['entry']?->rejected_at && !$person['entry']?->hired_at,
                                    ])
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    @foreach ($sections as $title => $rows)
                        <tbody @unless (collect($rows)->contains('different', true)) x-show="!differences" @endunless>
                            <tr class="compare-group">
                                <th colspan="{{ $items->count() + 1 }}" scope="rowgroup">{{ $title }}</th>
                            </tr>
                            @foreach ($rows as $row)
                                <tr @if ($row['different']) class="compare-different" @else x-show="!differences" @endif>
                                    <th scope="row">{{ $row['label'] }}@if ($row['different'])<span class="sr-only"> (differs)</span>@endif</th>
                                    @foreach ($row['cells'] as $key => $cell)
                                        <td>
                                            @if ($cell === null)
                                                <span class="compare-missing">{{ $row['missing'] }}</span>
                                            @elseif (isset($row['links'][$key]))
                                                <a class="em-link whitespace-pre-line" href="{{ $row['links'][$key] }}">{{ $cell }}</a>
                                            @else
                                                {{ $cell }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                    @unless (collect($sections)->collapse()->contains('different', true))
                        <tbody x-cloak x-show="differences"><tr><td colspan="{{ $items->count() + 1 }}">No differences in the available information.</td></tr></tbody>
                    @endunless
                </table>
            </div>
            <p class="text-sm">Interview ratings show the average out of five and the number of ratings in parentheses. Only submitted feedback you can access is included. Select a name to open the candidate record.</p>
        @endif
    </div>
</x-employer.layout>
