@php
    use App\Models\SupportTicket;
@endphp
<x-employer.layout title="Saved replies">
    <div class="em-heading">
        <div>
            <h1>Saved replies</h1>
            <p>Share reusable drafts with your support team. Staff can edit each reply before sending.</p>
        </div>
    </div>
    @include('support.tabs')
    <details id="new-reply" class="em-card support-template" @if (old('editor') === 'new') open @endif>
        <summary><flux:icon.plus class="size-5"/> Create a saved reply <flux:icon.chevron-down class="size-4 ms-auto"/></summary>
        @include('support.reply-editor', ['reply' => null])
    </details>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.chat-bubble-left-right class="size-5"/> Team library</h2>
            <span class="platform-context">{{ $replies->where('active', true)->count() }} active</span>
        </header>
        @forelse ($replies as $reply)
            <details class="support-template" id="reply-{{ $reply->id }}" @if (old('editor') === (string) $reply->id) open @endif>
                <summary>
                    <div>
                        <strong>{{ $reply->title }}</strong>
                        <small>{{ SupportTicket::CATEGORIES[$reply->category] ?? 'All categories' }} · Updated {{ $reply->updated_at->diffForHumans() }}</small>
                    </div>
                    <span class="em-badge ms-auto {{ $reply->active ? 'active' : '' }}">{{ $reply->active ? 'Active' : 'Archived' }}</span>
                    <flux:icon.chevron-down class="size-4"/>
                </summary>
                @include('support.reply-editor')
                <form method="POST" action="{{ route('admin.support.replies.availability', $reply) }}" class="support-availability"
                    data-confirm="{{ $reply->active ? 'Remove this reply from the team’s composer? You can restore it later.' : 'Make this reply available to all support staff?' }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $reply->revision }}">
                    <input type="hidden" name="active" value="{{ (int) !$reply->active }}">
                    <button class="em-btn" type="submit"><flux:icon.archive-box class="size-4"/> {{ $reply->active ? 'Archive' : 'Restore' }} reply</button>
                </form>
            </details>
        @empty
            <div class="em-empty"><h2>No saved replies yet</h2><p>Create a reply for a question you answer often.</p></div>
        @endforelse
    </section>
</x-employer.layout>
