@php
    use App\Models\ContentDispute;
    use App\Models\SkillEndorsement;
    $title = $staff ? 'Disputes & appeals' : 'My disputes & appeals';
    $tabs = ['active' => 'Awaiting review', 'waiting' => $staff ? 'Waiting for reply' : 'Needs your reply', 'resolved' => 'Resolved', 'all' => 'All cases'];
@endphp
<x-employer.layout :title="$title">
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ $staff ? 'Review private statements and explain your decision to the requester.' : 'Track your cases and reply when the review team needs more information.' }}</p>
        </div>
        @if (! $staff || auth()->user()->can(['employers.view', 'employers.update']))
            <a class="em-btn" href="{{ route($staff ? 'admin.disputes.ratings.index' : 'disputes.ratings.index') }}"><flux:icon.star class="size-4"/> Hiring ratings cases</a>
        @endif
        @if (isset($filters['case']))
            <a class="em-btn" href="{{ route($route) }}">Back to cases</a>
        @elseif ($staff)
            @can('reports.view')
                <a class="em-btn" href="{{ route('admin.analytics.trust-safety') }}"><flux:icon.chart-bar class="size-4"/> Trust &amp; safety analytics</a>
            @endcan
            <a class="em-btn" href="{{ route('admin.profile-reports.index') }}">Content moderation</a>
        @endif
    </div>
    @unless (isset($filters['case']))
        <form class="em-row items-end mb-5" method="GET">
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="grid gap-2 font-semibold">Case type
                <select name="kind">
                    <option value="">All types</option>
                    @foreach (ContentDispute::KINDS as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['kind'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="em-btn primary self-end"><flux:icon.funnel class="size-4"/> Filter</button>
        </form>
        <nav class="em-tabs" aria-label="Case status">
            @foreach ($tabs as $key => $label)
                <a href="{{ route($route, ['status' => $key] + $filters) }}" @if ($key === $status) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endunless
    <div class="grid gap-4">
        @forelse ($cases as $case)
            @php
                $report = $staff ? $case->report : null;
                $endorsement = $staff ? $case->endorsement : null;
                $profile = $endorsement && $endorsement->visibility !== 'private' ? $endorsement->contact->profile : null;
                $accept = match ($case->kind) {
                    'ownership' => 'Accept and hide this project for corrections',
                    'endorsement' => 'Accept and remove this endorsement',
                    'appeal' => $report?->hidden_at ? 'Accept and lift the hold' : 'Accept and end the correction request',
                };
            @endphp
            <article class="em-card em-fields min-w-0 wrap-anywhere">
                <div class="em-row justify-between">
                    <div>
                        <h2>{{ ContentDispute::KINDS[$case->kind] }} · #{{ $case->id }}</h2>
                        <p>{{ $case->label }}</p>
                    </div>
                    <span class="em-badge {{ $case->resolved_at ? ($case->status === 'accepted' ? 'active' : 'draft') : 'pending' }}">{{ ContentDispute::STATUSES[$case->status] }}</span>
                </div>
                @if ($report)
                    <div class="em-row">
                        @if (!$case->resolved_at)
                            <form method="POST" data-inspect-review="profile-review" action="{{ route('admin.profile-reports.inspect', $report) }}">
                                @csrf
                                <button class="em-btn compact" aria-haspopup="dialog"><flux:icon.eye class="size-4"/> Review content</button>
                            </form>
                        @endif
                        <a class="em-link" href="{{ route('admin.profile-reports.index', ['report' => $report->id]) }}">Report #{{ $report->id }} and decision history →</a>
                        @if ($report->subject()?->revision !== $report->revision)<small>Content changed or removed since reported</small>@endif
                    </div>
                @elseif ($endorsement)
                    <p>@if ($profile){{ SkillEndorsement::skills($profile)[$endorsement->skill_key] ?? 'Skill unavailable' }} · @endif
                        {{ $endorsement->contact->company?->name ?? 'Former company' }} · {{ ucfirst($endorsement->status) }} · {{ $endorsement->responded_at?->format('M j, Y') }}</p>
                @endif
                <ol class="grid gap-3">
                    @foreach ($case->history as $entry)
                        <li class="rounded-lg bg-[var(--soft)] p-4">
                            <div class="em-row justify-between">
                                <strong>{{ in_array($entry['status'], ['open', 'replied']) ? ($staff ? 'Requester' : 'You') : 'Review team · '.ContentDispute::STATUSES[$entry['status']] }}</strong>
                                <small>{{ \Illuminate\Support\Carbon::parse($entry['at'])->format('M j, Y · H:i T') }}</small>
                            </div>
                            <p class="mt-1 whitespace-pre-line">{{ $entry['message'] }}</p>
                        </li>
                    @endforeach
                </ol>
                @if ($staff && !$case->resolved_at)
                    <form method="POST" class="grid gap-3" action="{{ route('admin.disputes.review', $case) }}"
                          data-confirm="Send this response for case #{{ $case->id }} and apply the selected action? Final decisions close the case."
                          x-data @change="if ($event.target.name === 'decision') $el.dataset.confirm = 'Send this response for case #{{ $case->id }}? ' + $event.target.selectedOptions[0].textContent + '.'">
                        @csrf @method('PATCH')
                        <input type="hidden" name="version" value="{{ $case->version }}">
                        @if ($report)
                            <input type="hidden" name="report_version" value="{{ $report->version }}">
                            <input type="hidden" name="revision" value="{{ $report->subject()?->revision ?? 0 }}">
                        @endif
                        <label>Action
                            <select name="decision" required>
                                <option value="">Choose an action</option>
                                @if ($case->status !== 'waiting')<option value="waiting">Request more information</option>@endif
                                @if ($case->kind === 'appeal' || $endorsement?->status === 'endorsed' || $report?->inspectable())
                                    <option value="accepted">{{ $accept }}</option>
                                @endif
                                <option value="declined">Decline without changing the content</option>
                                <option value="closed">Close without action</option>
                            </select>
                        </label>
                        <label>Response to requester
                            <textarea name="message" rows="3" required minlength="10" maxlength="2000" placeholder="Explain your decision or what information you need. Omit private details about other people."></textarea>
                        </label>
                        <button class="em-btn primary justify-self-start"><flux:icon.paper-airplane class="size-4"/> Send response</button>
                    </form>
                @elseif (!$staff && $case->status === 'waiting')
                    <form method="POST" class="grid gap-3" action="{{ route('disputes.reply', $case) }}" data-confirm="Send your reply to the review team?">
                        @csrf
                        <input type="hidden" name="version" value="{{ $case->version }}">
                        <label>Reply to the review team
                            <textarea name="message" rows="3" required minlength="15" maxlength="2000" placeholder="Provide the requested details. Leave out personal documents."></textarea>
                        </label>
                        <button class="em-btn primary justify-self-start"><flux:icon.paper-airplane class="size-4"/> Send reply</button>
                    </form>
                @endif
            </article>
        @empty
            <section class="em-card em-empty">
                <flux:icon.scale class="size-7"/><h2>No matching cases</h2>
                @unless ($staff)<p>Appeal from a correction notice, dispute a skill endorsement, or report stolen work from a portfolio project.</p>@endunless
            </section>
        @endforelse
        {{ $cases->links() }}
    </div>
    @if ($staff)
        <dialog class="account-dialog pm-review-dialog" id="profile-review" aria-labelledby="profile-review-title"></dialog>
        <x-board.toasts templates-only/>
    @endif
</x-employer.layout>
