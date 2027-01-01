@php
    use App\Models\ProfileReport;
    use App\Models\ProfileModerationEvent;
    $tabs = [
        'open' => ['Open', $counts->total - $counts->reviewed - $counts->waiting - $counts->submitted],
        'submitted' => ['Ready for review', $counts->submitted],
        'waiting' => ['Waiting for candidate', $counts->waiting],
        'hidden' => ['Hidden', $counts->hidden],
        'reviewed' => ['Reviewed', $counts->reviewed],
        'all' => ['All', $counts->total],
    ];
@endphp
<x-employer.layout title="Content moderation">
    <div class="em-heading">
        <div>
            <h1>Content moderation</h1>
            <p>Review reported profiles, projects and photos. A hold lasts until a moderator lifts it.</p>
        </div>
        @can('reports.view')
            <a class="em-btn" href="{{ route('admin.analytics.trust-safety') }}"><flux:icon.chart-bar class="size-4"/> Trust &amp; safety analytics</a>
        @endcan
        <a class="em-btn" href="{{ route('admin.disputes.index') }}"><flux:icon.scale class="size-4"/> Disputes &amp; appeals</a>
        @if (isset($filters['report']))
            <a class="em-btn" href="{{ route('admin.profile-reports.index') }}">Back to queue</a>
        @endif
    </div>
    @unless (isset($filters['report']))
        <form method="GET" class="em-card em-fields mb-5">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="grid items-end gap-4 md:grid-cols-[1fr_2fr_auto]">
                <label>Content
                    <select name="type">
                        <option value="">All content</option>
                        @foreach (['profile'=>'Profile', 'project'=>'Project', 'photo'=>'Project photo'] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Reason
                    <select name="reason">
                        <option value="">All reasons</option>
                        @foreach ($reasons as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['reason'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="em-row">
                    <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                    <a class="em-link" href="{{ route('admin.profile-reports.index') }}">Reset</a>
                </div>
            </div>
        </form>
        <nav class="em-tabs" aria-label="Report status">
            @foreach ($tabs as $key => [$label, $count])
                <a href="{{ route('admin.profile-reports.index', ['status' => $key] + $filters) }}" @if ($status === $key) aria-current="page" @endif>
                    {{ $label }} · {{ (int) $count }}
                </a>
            @endforeach
        </nav>
    @endunless
    <div class="grid gap-4">
        @forelse ($reports as $report)
            @php
                $profile = $report->profile;
                $item = $report->subject();
                $active = $item?->moderation;
                $public = $profile->visibility === 'public' && !$profile->moderation?->hidden_at
                    && (!$report->portfolio_project_id || ($item?->visibility === 'profile' && !$active?->hidden_at));
            @endphp
            <article class="em-card em-fields min-w-0 wrap-anywhere">
                <div class="em-row">
                    <span class="em-badge draft">{{ ProfileReport::PARTS[$report->part] }}</span>
                    <small>Report #{{ $report->id }} · {{ $report->created_at->format('M j, Y · H:i T') }}</small>
                    @if ($report->reviewed_at)
                        <span class="em-badge active">Reviewed {{ $report->reviewed_at->format('M j, Y') }}</span>
                        @if ($report->violation_confirmed)<span class="em-badge suspended">Violation confirmed</span>@endif
                    @else
                        @if ($report->hidden_at)<span class="em-badge suspended">Hidden</span>@endif
                        <span class="em-badge {{ $report->submitted_at ? 'active' : 'pending' }}">
                            {{ $report->submitted_at ? 'Ready for review' : ($report->requested_at ? 'Waiting for candidate' : 'Open') }}
                        </span>
                    @endif
                </div>
                <div>
                    <h2>{{ $reasons[$report->reason] }}</h2>
                    <p>{{ $report->label }} · {{ $report->portfolio_project_id ? 'Project #'.$report->portfolio_project_id : 'Profile #'.$profile->id }}
                        @if (!$item) · Removed @elseif ($item->revision !== $report->revision) · Changed since reported @endif
                    </p>
                </div>
                @if ($report->details)<p class="whitespace-pre-line">{{ $report->details }}</p>@endif
                @if ($report->events->isNotEmpty())
                    <details class="rounded-lg bg-[var(--soft)] p-4">
                        <summary data-decision-history class="cursor-pointer font-semibold">Decision history ({{ $report->events->count() }})</summary>
                        @foreach ($report->events as $event)
                            <div class="mt-3 grid gap-1 border-t border-[var(--line)] pt-3">
                                <strong>{{ ProfileModerationEvent::ACTIONS[$event->action] }}</strong>
                                <small>{{ $event->actor?->name ?? 'Deleted account' }} · {{ $event->created_at->format('M j, Y · H:i T') }}
                                    @if ($event->revision) · Version {{ $event->revision }} @endif
                                </small>
                                @if ($event->message)
                                    <p class="whitespace-pre-line"><strong>{{ $event->action === 'submit' ? 'Candidate response' : 'Sent to candidate' }}</strong> · {{ $event->message }}</p>
                                @endif
                                @if ($event->note)<p class="whitespace-pre-line"><strong>Staff only</strong> · {{ $event->note }}</p>@endif
                            </div>
                        @endforeach
                    </details>
                @endif
                <div class="em-row">
                    @if (!$report->reviewed_at)
                        @if ($active && !$active->is($report))
                            <a class="em-btn compact primary" href="{{ route('admin.profile-reports.index', ['report'=>$active->id]) }}">Open active review #{{ $active->id }}</a>
                        @else
                            <form method="POST" data-inspect-review="profile-review" action="{{ route('admin.profile-reports.inspect', $report) }}">
                                @csrf
                                <button class="em-btn compact primary" aria-haspopup="dialog"><flux:icon.eye class="size-4"/> Review content</button>
                            </form>
                        @endif
                        @if ($report->activeDispute)
                            <a class="em-btn compact" href="{{ route('admin.disputes.index', ['case' => $report->activeDispute->id]) }}">Review dispute #{{ $report->activeDispute->id }}</a>
                        @elseif (!$report->requested_at || !$item)
                            <form method="POST" action="{{ route('admin.profile-reports.review', $report) }}"
                                  data-confirm="Mark report #{{ $report->id }} as reviewed? This closes the report without changing the profile or project.">
                                @csrf @method('PATCH')
                                <input type="hidden" name="action" value="close">
                                <input type="hidden" name="version" value="{{ $report->version }}">
                                <button class="em-btn compact"><flux:icon.check class="size-4"/> Mark reviewed</button>
                            </form>
                        @endif
                    @endif
                    <a class="em-btn compact" href="{{ route('admin.users.show', $profile->user_id) }}"><flux:icon.user class="size-4"/> View account</a>
                    @if ($public)
                        <a class="em-link" href="{{ $profile->url() }}{{ $report->portfolio_project_id ? '#portfolio-project-'.$report->portfolio_project_id : '' }}" target="_blank" rel="noopener noreferrer">
                            View public {{ $report->portfolio_project_id ? 'project' : 'profile' }} ↗
                        </a>
                    @endif
                </div>
            </article>
        @empty
            <section class="em-card em-empty"><flux:icon.flag class="size-7"/><h2>No matching reports</h2></section>
        @endforelse
        {{ $reports->links() }}
    </div>
    <dialog class="account-dialog pm-review-dialog" id="profile-review" aria-labelledby="profile-review-title"></dialog>
    <x-board.toasts templates-only/>
</x-employer.layout>
