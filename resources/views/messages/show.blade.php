@php
    $routes = $question ? 'messages.questions.' : 'messages.';
    $name = $employer ? ($question ? $thread->candidateLabel() : $thread->profile->display_name) : $thread->company->name;
    $archived = $thread->{$thread->archiveColumn($viewer)};
    $canReply = $employer || $viewer->can('profile.own.update');
    $until = $viewer->messagingPauseUntil();
    $latestPage = !$page->previousPageUrl();
@endphp
<x-employer.layout title="Messages">
    <a class="em-link" href="{{ route('messages.index', $archived ? ['folder' => 'archived'] : []) }}">← {{ $archived ? 'Archived conversations' : 'Messages' }}</a>
    <div class="pm-grid">
        <section class="em-card pm-thread" aria-label="Conversation with {{ $name }}" @if ($latestPage) x-data="privateThread" data-url="{{ route($routes.'show', $thread->id) }}" data-read="{{ route($routes.'read', $thread->id) }}" @endif>
            <header class="pm-header">
                @include('messages.avatar')
                <div class="min-w-0">
                    <h1>{{ $name }}</h1>
                    @if ($employer)
                        <p>Messaging as {{ $thread->company->name }}</p>
                    @else
                        <div data-recruiting-identity>@include('messages.identity')</div>
                    @endif
                    @if ($question)
                        <p>{{ $thread->label() }} · <strong data-question-status>{{ $thread->statusLabel() }}</strong></p>
                    @endif
                    @if ($latestPage)<x-portal.live-status />@endif
                    <small data-archived @if (!$archived) hidden @endif>Archived</small>
                </div>
                <flux:icon.lock-closed class="ms-auto size-5 shrink-0" aria-label="Private conversation"/>
            </header>
            <div class="pm-history" tabindex="0" aria-label="Message history" x-ref="history">
                @if ($page->nextPageUrl())
                    <a class="em-link" href="{{ $page->nextPageUrl() }}">Older messages ↑</a>
                @elseif ($question)
                    <p class="pm-start">Question asked · {{ $thread->created_at->format('M j, Y') }}</p>
                @else
                    <p class="pm-start">Request accepted · {{ $thread->responded_at?->format('M j, Y') }}</p>
                @endif
                <div x-ref="entries" role="log" aria-label="Private messages" aria-live="polite">
                    @include('messages.entries')
                </div>
                @if ($entries->isEmpty())
                    <div class="pm-welcome">
                        <flux:icon.chat-bubble-left-right class="size-8"/>
                        <h2>Start the conversation</h2>
                        <p>{{ $employer ? 'Share more about the role or suggest a time to talk.' : 'Ask about the role or suggest a time to talk.' }}</p>
                    </div>
                @endif
                @if (!$latestPage)
                    <a class="em-link" href="{{ $page->previousPageUrl() }}">Newer messages ↓</a>
                @endif
            </div>
            @if (!$latestPage)
                <a class="em-btn m-4" href="{{ route($routes.'show', $thread->id) }}">Back to latest messages</a>
            @else
                <button type="button" x-ref="jump" hidden class="em-btn primary compact mx-auto my-2" @click="jump()">New messages ↓</button>
                <p class="pm-status" x-ref="status" role="status" hidden></p>
                @if ($until)
                    @csrf
                    @include('messages.pause')
                @elseif ($canReply)
                    <form class="pm-compose" action="{{ route($routes.'store', $thread->id) }}" method="post" x-ref="compose" @submit.prevent="send()">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ Str::uuid() }}">
                        <label class="sr-only" for="pm-body">Message to {{ $name }}</label>
                        <textarea id="pm-body" name="body" rows="3" required maxlength="3000" placeholder="Write a message…" aria-describedby="pm-privacy" @keydown.ctrl.enter.prevent="$el.form.requestSubmit()" @keydown.meta.enter.prevent="$el.form.requestSubmit()"></textarea>
                        <div class="flex flex-wrap items-center gap-3">
                            <small id="pm-privacy" class="min-w-32 flex-1">
                                Your email stays private unless you share it.
                                @unless ($employer)
                                    Never send money, bank details or login codes. <a class="em-link" href="{{ route('safety') }}">Safety tips</a>
                                @endunless
                            </small>
                            <button type="submit" class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send</button>
                        </div>
                    </form>
                @else
                    @csrf
                    <p class="p-4">You have read-only access.</p>
                @endif
            @endif
        </section>
        @include('messages.report-dialog')
        <aside>
            <section class="em-card pm-context">
                @if ($question)
                    <h2>Private question</h2>
                    @if ($employer)
                        <p>{{ $thread->shared_name ? 'The candidate shared their name for this conversation.' : 'The candidate chose to keep their name private.' }} This question does not grant recruiting access.</p>
                        @if ($viewer->can(['company.own.view', 'company.own.update']))
                            <a class="em-link" rel="noreferrer" href="{{ route('employer.companies.faqs.create', [$thread->employer_id, 'topic' => $thread->topic]) }}">Create FAQ from this topic →</a>
                            <p>Only the topic carries over. Write a general answer without identifying the candidate.</p>
                        @endif
                    @else
                        <p>{{ $thread->shared_name ? 'You shared your name as '.$thread->shared_name.'.' : 'Your name is hidden. Avoid identifying details in your replies.' }} Your profile and email stay private.</p>
                    @endif
                    @if ($thread->first_answered_at)
                        <small>First reply · {{ $thread->first_answered_at->format('M j, Y · H:i T') }}</small>
                    @endif
                @else
                    <h2>Introduction</h2>
                    <div class="whitespace-pre-line">{{ $thread->introduction }}</div>
                    @unless ($employer)<x-recruitment-safety :text="$thread->introduction"/>@endunless
                @endif
                @if ($thread->job && $thread->job->employer_id === $thread->employer_id)
                    <a class="em-link" href="{{ $thread->job->publicUrl() }}"><flux:icon.briefcase class="size-4"/>{{ $thread->job->title }}</a>
                @endif
                @if ($employer && !$question)
                    @unless ($thread->profile->moderation?->hidden_at)
                        <a class="em-link" href="{{ $thread->profile->url() }}"><flux:icon.user class="size-4"/> View candidate profile</a>
                    @endunless
                @elseif (!$employer && $thread->company->showsCareerLink())
                    <a class="em-link" href="{{ $thread->company->publicUrl() }}"><flux:icon.building-office class="size-4"/> View company</a>
                @endif
            </section>
            <section class="em-card pm-context">
                <h2>Conversation settings</h2>
                @if (!$question && $viewer->can('use-interviews'))
                    <a class="em-btn" href="{{ route('interviews.index') }}"><flux:icon.calendar-days class="size-4"/> Interviews</a>
                @endif
                <form method="post" action="{{ route($routes.'update', $thread->id) }}" data-archive>
                    @csrf @method('PATCH')
                    <input type="hidden" name="action" value="{{ $archived ? 'restore' : 'archive' }}">
                    <button class="em-btn"><flux:icon.archive-box class="size-4"/> <span>{{ $archived ? 'Move to inbox' : 'Archive' }}</span></button>
                </form>
                <small>New messages return this conversation to your inbox.</small>
                @if ($canReply)
                    <form method="post" action="{{ route($routes.'update', $thread->id) }}" data-confirm="{{ $question ? 'End this private question? Both of you will lose access to the conversation.' : 'Both of you will lose access to this conversation, interviews, endorsements and shared references. The request will close and cannot be reopened.' }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="action" value="end">
                        <button class="em-btn danger"><flux:icon.x-circle class="size-4"/> End conversation</button>
                    </form>
                    @if ($question)
                        <form method="post" action="{{ route('messages.questions.block', $thread) }}" data-confirm="Close all private questions between these accounts and prevent new ones across this employer’s companies? Other recruiting conversations are unchanged.">
                            @csrf
                            <button class="em-btn danger"><flux:icon.no-symbol class="size-4"/> Block questions</button>
                        </form>
                    @elseif (!$employer)
                        <form method="post" action="{{ route('candidate.contacts.respond', $thread->id) }}" data-confirm="End this conversation, remove endorsements and shared references and stop new requests across all companies on this account? We won’t notify the employer.">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="block">
                            <button class="em-btn danger"><flux:icon.no-symbol class="size-4"/> Block employer</button>
                        </form>
                    @endif
                @endif
                <a class="em-link" href="{{ route('support.create', ['category' => 'fraud']) }}"><flux:icon.flag class="size-4"/> Contact support</a>
            </section>
        </aside>
    </div>
    <template id="board-toast"><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
    <template id="board-error-toast"><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
</x-employer.layout>
