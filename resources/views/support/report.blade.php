@php
    use App\Models\SupportTicket;
@endphp
<x-employer.layout title="Support reports">
    <div class="em-heading">
        <div>
            <h1>Support reports</h1>
            <p>Requests verified {{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
        </div>
        <nav class="analytics-period" aria-label="Reporting period">
            @foreach ([7, 30, 90] as $length)
                <a href="{{ route('admin.support.report', ['days' => $length]) }}" @if ($length === $days) aria-current="page" @endif>{{ $length }} days</a>
            @endforeach
        </nav>
    </div>
    @include('support.tabs')
    <div class="portal-metrics">
        @foreach ([
            ['Received', number_format($received), number_format($guests).' from guests'],
            ['Answered', number_format($answered), 'At least one staff reply'],
            ['Average first reply', $average, 'From verification to first reply'],
            ['Resolved or closed', number_format($resolved), $received ? round(100 * $resolved / $received).'% of requests' : 'No requests in range'],
            ['Open', number_format($open), 'Status is open'],
            ['Unresolved', number_format($received - $resolved), 'Open, in progress or waiting'],
            ['Average resolution time', $resolution, 'From verification to resolution or closure'],
            ['Satisfaction', $satisfaction, number_format($ratings).' ratings from requesters'],
        ] as [$label, $value, $description])
            <div class="em-card support-stat"><span>{{ $label }}</span><strong>{{ $value }}</strong><small>{{ $description }}</small></div>
        @endforeach
    </div>
    <div class="support-grid">
        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.inbox class="size-5"/> Current workload</h2><span class="platform-context">All dates</span></header>
            @if ($workload->isNotEmpty())
                <div class="support-table">
                    <table>
                        <thead><tr><th>Assignee</th><th>Needs reply</th><th>Overdue</th><th>Waiting on requester</th></tr></thead>
                        <tbody>
                            @foreach ($workload as $row)
                                <tr>
                                    <th><a class="em-link" href="{{ route('admin.support.index', ['agent' => $row->assigned_to ?? 0]) }}">{{ $row->assignee?->name ?? 'Unassigned' }}</a></th>
                                    <td data-label="Needs reply">{{ $row->pending }}</td>
                                    <td data-label="Overdue" @class(['support-late' => $row->overdue])>{{ $row->overdue }}</td>
                                    <td data-label="Waiting">{{ $row->waiting }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="em-empty"><flux:icon.check-circle/><h2>No outstanding requests</h2></div>
            @endif
        </section>
        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> By category</h2><span class="platform-context">{{ $days }} days</span></header>
            <div class="em-fields">
                @forelse (array_filter($categories) as $key => $count)
                    <div class="support-share">
                        <div class="em-row justify-between"><span>{{ SupportTicket::CATEGORIES[$key] }}</span><strong>{{ number_format($count) }}</strong></div>
                        <progress value="{{ $count }}" max="{{ $received }}" aria-label="{{ SupportTicket::CATEGORIES[$key] }}"></progress>
                    </div>
                @empty
                    <p>No requests entered the queue in this period.</p>
                @endforelse
            </div>
        </section>
    </div>
    <section class="portal-section">
        <header class="portal-section-title"><h2><flux:icon.book-open class="size-5"/> Help article effectiveness</h2><span class="platform-context">Votes cast in {{ $days }} days</span></header>
        <div class="support-table">
            <table>
                <thead><tr><th>Published article</th><th>Yes</th><th>No</th><th>Helpful</th></tr></thead>
                <tbody>
                    @forelse ($articles as $article)
                        <tr>
                            <th><a class="em-link" href="{{ $article->publicUrl() }}">{{ $article->title }}</a></th>
                            <td data-label="Yes">{{ $article->helpful }}</td>
                            <td data-label="No">{{ $article->total - $article->helpful }}</td>
                            <td data-label="Helpful">{{ $article->total ? round(100 * $article->helpful / $article->total).'%' : 'No votes' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No published articles yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $articles->links() }}
    </section>
</x-employer.layout>
