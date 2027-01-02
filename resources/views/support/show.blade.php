@php
    use App\Models\SupportTicket;
    $prefix = $staff ? 'admin.support.' : ($guest ? 'guest.support.' : 'support.');
    $closed = $ticket->status === 'closed';
    $requester = $ticket->requester?->name ?? $ticket->guest_name ?? 'Former member';
@endphp
<x-support-layout :guest="$guest" :title="$staff ? 'Support ticket' : 'Support request'">
    @unless ($guest)
        <a class="em-link" href="{{ route($prefix.'index') }}">← {{ $staff ? 'Support queue' : 'My requests' }}</a>
    @endunless
    <div class="em-heading">
        <div>
            <div class="em-kicker">{{ $ticket->number() }} · {{ SupportTicket::FEEDBACK[$ticket->feedback_type] ?? SupportTicket::CATEGORIES[$ticket->category] }}</div>
            <h1>{{ $ticket->subject }}</h1>
            <p>Opened {{ $ticket->created_at->format('M j, Y · H:i T') }} · {{ SupportTicket::PRIORITIES[$ticket->priority] }} priority</p>
        </div>
        <span class="em-badge {{ $ticket->waitingForStaff() ? 'pending' : 'active' }}">{{ !$staff && $ticket->status === 'waiting' ? 'Awaiting your reply' : SupportTicket::STATUSES[$ticket->status] }}</span>
    </div>
    <div class="support-grid">
        <div>
            <section class="em-card">
                <header class="support-heading"><flux:icon.chat-bubble-left-right class="size-5"/><h2>Conversation</h2></header>
                @if ($messages->hasPages())<div class="p-4">{{ $messages->links() }}</div>@endif
                @foreach ($messages->getCollection()->reverse() as $entry)
                    <article @class(['support-entry','support-private' => $entry->internal]) @if ($loop->last) id="latest" @endif>
                        <header>
                            <span class="support-symbol"><flux:icon :icon="$entry->internal ? 'lock-closed' : ($entry->staff ? 'lifebuoy' : 'user-circle')" class="size-5"/></span>
                            <div>
                                <strong>{{ $entry->staff ? ($staff ? ($entry->author?->name ?? 'Support team') : 'Car Business Jobs support') : ($staff ? $requester : 'You') }}</strong>
                                @if ($entry->internal)<span class="support-private-label">Internal note · Staff only</span>@endif
                                <small>{{ $entry->created_at->format('M j, Y · H:i T') }}</small>
                            </div>
                        </header>
                        @if ($entry->decision)<div class="em-kicker mt-4">Decision · {{ SupportTicket::DECISIONS[$entry->decision] }}</div>@endif
                        <div class="support-body">{{ $entry->body }}</div>
                        @if ($entry->attachments)
                            @include('support.attachments')
                        @endif
                    </article>
                @endforeach
            </section>
            @if (isset(SupportTicket::SAFETY[$ticket->category]))
                <section class="em-card em-fields">
                    <h2>Resolution history</h2>
                    @forelse ($ticket->conversation(false)->whereNotNull('decision')->latest('id')->get() as $decision)
                        <details>
                            <summary class="cursor-pointer">{{ $decision->created_at->format('M j, Y') }} · {{ SupportTicket::DECISIONS[$decision->decision] }}</summary>
                            <p class="whitespace-pre-line mt-2">{{ $decision->body }}</p>
                        </details>
                    @empty
                        <p>No decision has been recorded.</p>
                    @endforelse
                </section>
            @endif
            @if ($closed)
                <div class="em-card em-fields">
                    <h2>Request closed</h2>
                    @if ($ticket->auto_closed_at)
                        <p>This request was closed automatically after inactivity on {{ $ticket->auto_closed_at->format('M j, Y') }}.</p>
                    @endif
                    @if ($staff)
                        <p>Reopen this ticket in Ticket details to send a public reply.</p>
                    @else
                        <a class="em-link" href="{{ route($prefix.'create') }}">Start another request →</a>
                    @endif
                </div>
            @endif
            @if (!$staff && in_array($ticket->status, ['resolved','closed'], true))
                <section class="em-card em-fields">
                    @if ($ticket->rating)
                        <p>Thank you for rating your support experience {{ $ticket->rating }} out of 5.</p>
                    @else
                        <form method="POST" action="{{ route($prefix.'rate', $ticket) }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $ticket->revision }}">
                            <fieldset>
                                <legend class="font-semibold">How satisfied were you with the support you received?</legend>
                                <p class="my-2 text-sm">Choose a rating from 1 (very dissatisfied) to 5 (very satisfied).</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach (range(1, 5) as $score)
                                        <button class="em-btn" name="rating" value="{{ $score }}" aria-label="{{ $score }} out of 5">{{ $score }} <flux:icon.star class="size-4 text-amber-500"/></button>
                                    @endforeach
                                </div>
                            </fieldset>
                        </form>
                    @endif
                </section>
            @endif
            @if (!$closed || $staff)
                <section class="em-card" x-data="{ note: @js($closed || old('mode') === 'note') }">
                    @if ($staff && !$closed)
                        <div class="support-switch" role="group" aria-label="Message visibility">
                            <button type="button" :aria-pressed="!note" @click="note = false"><flux:icon.paper-airplane class="size-4"/> Reply</button>
                            <button type="button" :aria-pressed="note" @click="note = true"><flux:icon.lock-closed class="size-4"/> Internal note</button>
                        </div>
                    @endif
                    @foreach ($staff ? ($closed ? ['note'] : ['reply', 'note']) : ['reply'] as $mode)
                        @php($private = $mode === 'note')
                        <form method="POST" action="{{ route($prefix.'reply', $ticket) }}" enctype="multipart/form-data" data-ticket-form
                            @class(['em-fields', 'support-private' => $private])
                            @if ($staff)
                                x-cloak x-show="{{ $private ? 'note' : '!note' }}"
                                data-confirm="{{ $private ? 'Only support staff will see this note and its files.' : 'This reply and all attached files will be shared with the requester.' }}"
                            @endif>
                            @csrf
                            @if ($staff)<input type="hidden" name="mode" value="{{ $mode }}">@endif
                            <div>
                                <h2>{{ $private ? 'Add an internal note' : 'Continue the conversation' }}</h2>
                                <p>{{ $private ? 'Only support staff can see this note and its files.' : ($staff ? 'The requester will see your reply and attachments.' : 'Your message and files will be shared with our support team.') }}</p>
                                @if (!$private && $ticket->status === 'resolved')<p>Sending a reply will reopen this request.</p>@endif
                            </div>
                            @if ($staff && !$private)
                                <div class="support-compose">
                                    <label>Saved reply
                                        <select data-reply-picker>
                                            <option value="">Choose a draft</option>
                                            @foreach ($replies as $reply)
                                                <option value="{{ $reply->id }}" data-draft="{{ $reply->draft($requester, $ticket) }}">{{ $reply->title }} · {{ SupportTicket::CATEGORIES[$reply->category] ?? 'All categories' }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button class="em-btn" type="button" data-insert-reply disabled><flux:icon.plus class="size-4"/> Insert</button>
                                </div>
                                <small data-draft-status role="status" hidden></small>
                            @endif
                            @if ($staff && !$private && $ticket->status !== 'resolved' && isset(SupportTicket::SAFETY[$ticket->category]))
                                @if ($ticket->decisions(auth()->user()))
                                    <input type="hidden" name="revision" value="{{ $ticket->revision }}">
                                    <label>Review decision
                                        <select name="decision">
                                            <option value="">Reply without resolving</option>
                                            @foreach ($ticket->decisions(auth()->user()) as $value => $label)
                                                <option value="{{ $value }}">{{ $label }} and resolve</option>
                                            @endforeach
                                        </select>
                                        <small>A decision resolves this case. Handle changes to the account, company or listing separately. Explain the outcome in your reply.</small>
                                    </label>
                                @else
                                    <p>A moderator with access to this type of case must record the decision.</p>
                                @endif
                            @endif
                            <textarea name="body" aria-label="{{ $private ? 'Internal note' : 'Reply' }}" required maxlength="8000" rows="5"
                                placeholder="{{ $private ? 'Write a private note for support staff' : 'Write a reply' }}">{{ old('mode', 'reply') === $mode ? old('body') : '' }}</textarea>
                            @include('support.uploader')
                            <button type="submit" class="em-btn primary"><flux:icon :icon="$private ? 'lock-closed' : 'paper-airplane'" class="size-4"/> {{ $private ? 'Add internal note' : 'Send reply' }}</button>
                        </form>
                    @endforeach
                </section>
            @endif
        </div>
        <aside>
            @if ($ticket->feedback_type === 'idea')
                @if ($staff)
                    @include('support.feature-link')
                @elseif ($ticket->featureIdea?->published)
                    <section class="em-card em-fields">
                        <h2>Related feature request</h2>
                        <a class="em-link" href="{{ route('features.index', ['q' => $ticket->featureIdea->title]) }}">{{ $ticket->featureIdea->title }} →</a>
                        <p>{{ \App\Models\FeatureIdea::STAGES[$ticket->featureIdea->stage] }}</p>
                    </section>
                @endif
            @endif
            @if ($staff)
                <section class="em-card">
                    <header class="support-heading"><flux:icon.ticket class="size-5"/><h2>Ticket details</h2></header>
                    <form method="POST" action="{{ route('admin.support.manage', $ticket) }}" class="em-fields" data-confirm="Update this ticket? A status change will notify the requester.">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="revision" value="{{ $ticket->revision }}">
                        <div>
                            <small>{{ $ticket->guest() ? 'Guest requester' : 'Requester' }}</small>
                            @if ($ticket->user_id && auth()->user()->can('users.view'))
                                <a class="em-link" href="{{ route('admin.users.show', $ticket->user_id) }}">{{ $requester }} ↗</a>
                            @else
                                <strong>{{ $requester }}</strong>
                            @endif
                            <p>{{ $ticket->requester?->email ?? $ticket->guest_email }}</p>
                        </div>
                        @if ($ticket->response_due_at)
                            <div><small>Reply due</small><strong @class(['support-late' => $ticket->response_due_at->isPast()])>{{ $ticket->response_due_at->format('M j, Y · H:i T') }}</strong></div>
                        @endif
                        @if ($ticket->waiting_since && $ticket->status === 'waiting')
                            <div>
                                <small>Waiting for requester since</small>
                                <strong>{{ $ticket->waiting_since->format('M j, Y · H:i T') }}</strong>
                                @if ($ticket->reminded_at)<small>Reminder processed {{ $ticket->reminded_at->diffForHumans() }}</small>@endif
                            </div>
                        @elseif ($ticket->overdue_alerted_at)
                            <small>Overdue alert processed {{ $ticket->overdue_alerted_at->diffForHumans() }}</small>
                        @endif
                        <label>Assigned to<select name="assigned_to">
                            <option value="">Unassigned</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}" @selected($agent->id === $ticket->assigned_to)>{{ $agent->name }}{{ $agent->is(auth()->user()) ? ' (you)' : '' }}</option>
                            @endforeach
                        </select></label>
                        @foreach (['status' => SupportTicket::STATUSES, 'priority' => SupportTicket::PRIORITIES, 'category' => SupportTicket::CATEGORIES] as $field => $options)
                            <label>{{ ucfirst($field) }}<select name="{{ $field }}" required>
                                @foreach ($options as $key => $label)
                                    @continue($field === 'category' && $key !== $ticket->category && (isset(SupportTicket::SAFETY[$key]) || isset(SupportTicket::SAFETY[$ticket->category])))
                                    @continue($field === 'status' && isset(SupportTicket::SAFETY[$ticket->category]) && !in_array($ticket->status, ['closed','resolved']) && in_array($key, ['closed','resolved']))
                                    <option value="{{ $key }}" @selected($ticket->$field === $key)>{{ $label }}</option>
                                @endforeach
                            </select></label>
                        @endforeach
                        <button class="em-btn primary" type="submit">Save details</button>
                    </form>
                </section>
                @if ($ticket->category === 'messaging_appeal' && $ticket->related_user_id && auth()->user()->can('messages.moderate'))
                    <a class="em-btn" href="{{ route('admin.message-reports.index', ['sender' => $ticket->related_user_id, 'status' => 'confirmed']) }}">Review messaging restrictions →</a>
                @endif
                @include('support.related')
            @else
                <section class="em-card em-fields">
                    <h2>Keep your request private</h2>
                    <p>Never share passwords, payment details or recovery codes in a message or attachment.</p>
                    @if ($guest)<p>Keep your email to request another access link later.</p>@endif
                    <a class="em-link" href="{{ route('help.index') }}">Browse the Help Center →</a>
                </section>
            @endif
        </aside>
    </div>
    @include('support.preview')
</x-support-layout>
