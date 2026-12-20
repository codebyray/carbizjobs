@php
    use App\Models\MessageReport;
    $base = Arr::only($filters, ['sender', 'reason']);
@endphp
<x-employer.layout title="Message reports">
    <div class="em-heading">
        <div><h1>Message reports</h1><p>Review individual messages flagged by recipients. Opening a report records your access in the audit log.</p></div>
        @can('audit.view')
            <a class="em-btn" href="{{ route('admin.audit.index', ['area' => 'Messaging']) }}"><flux:icon.clock class="size-4"/> Audit history</a>
        @endcan
    </div>
    <nav class="em-tabs" aria-label="Review status">
        @foreach (['open'=>'Open','confirmed'=>'Confirmed','dismissed'=>'Dismissed','paused'=>'Paused','all'=>'All'] as $key => $label)
            <a href="{{ route('admin.message-reports.index', $base + ['status'=>$key]) }}" @if ($status === $key && empty($filters['report'])) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.flag class="size-5"/> {{ isset($filters['report']) ? 'Report #'.$filters['report'] : 'Review queue' }}</h2>
            <span class="platform-context">{{ $reports->total() }} {{ Str::plural('report', $reports->total()) }}</span>
        </header>
        <form class="pm-review-filter em-fields" method="get" action="{{ route('admin.message-reports.index') }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <label>Reason
                <select name="reason">
                    <option value="">All reasons</option>
                    @foreach (MessageReport::REASONS as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['reason'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sender ID
                <input type="number" min="1" name="sender" value="{{ $filters['sender'] ?? '' }}" placeholder="Any sender">
            </label>
            <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
            <a class="em-link" href="{{ route('admin.message-reports.index') }}">Reset</a>
        </form>
        @forelse ($reports as $report)
            <article class="pm-review-row">
                <div>
                    <small>Report #{{ $report->id }} · {{ $report->created_at->format('M j, Y · H:i T') }}</small>
                    <h2>{{ MessageReport::REASONS[$report->reason] }}</h2>
                    @if ($report->sender_id)
                        <a class="em-link" href="{{ route('admin.message-reports.index',['status'=>'all','sender'=>$report->sender_id]) }}">Sender #{{ $report->sender_id }} · {{ $history[$report->sender_id] ?? 0 }} confirmed</a>
                    @else
                        <small>Sender account deleted</small>
                    @endif
                </div>
                <span class="em-badge {{ $report->pausedNow() ? 'suspended' : ($report->reviewed_at ? 'draft' : 'pending') }}">{{ $report->pausedNow() ? 'Sending paused' : $report->statusLabel() }}</span>
                <form method="post" data-inspect-report action="{{ route('admin.message-reports.inspect', $report) }}">
                    @csrf
                    <button class="em-btn" aria-haspopup="dialog"><flux:icon.eye class="size-4"/> {{ $report->reviewed_at ? 'View decision' : 'Review' }}</button>
                </form>
            </article>
        @empty
            <div class="em-empty"><flux:icon.check-circle class="size-7"/><h2>No reports in this view</h2></div>
        @endforelse
    </section>
    {{ $reports->links() }}
    <dialog class="account-dialog pm-review-dialog" id="message-review" aria-labelledby="review-title"></dialog>
    <template id="board-error-toast"><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
</x-employer.layout>
