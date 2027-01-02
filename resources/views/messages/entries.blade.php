@foreach ($entries as $entry)
    @php($mine = $entry->sender_id === $viewer->id)
    <article @class(['pm-entry', 'mine' => $mine]) data-message="{{ $entry->id }}" @if (!$mine && !$entry->read_at) data-unread @endif>
        <div>{{ $entry->body }}</div>
        @unless ($mine || $employer)
            <x-recruitment-safety :text="$entry->body" :reportable="! $entry->report_exists"/>
        @endunless
        <small>{{ $mine ? 'You' : 'Received' }} · <time datetime="{{ $entry->created_at->toAtomString() }}">{{ $entry->created_at->format('M j, Y · H:i T') }}</time>
            @unless ($mine)
                @if ($entry->report_exists)
                    <a class="pm-report-link" href="{{ route('messages.reports.index') }}"><flux:icon.flag class="size-3.5"/> Reported</a>
                @else
                    <button type="button" class="pm-report-link" aria-haspopup="dialog" data-report-message="{{ route($entry->employer_question_id ? 'messages.questions.reports.store' : 'messages.reports.store', [$entry->employer_question_id ?? $entry->contact_request_id, $entry->id]) }}">
                        <flux:icon.flag class="size-3.5"/> Report
                    </button>
                @endif
            @endunless
        </small>
    </article>
@endforeach
