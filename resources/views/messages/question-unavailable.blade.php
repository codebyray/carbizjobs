<x-employer.layout title="Ask an employer">
    <div class="em-editor">
        <section class="em-card em-empty">
            <flux:icon.chat-bubble-left-right class="size-7"/>
            <h1>Questions unavailable</h1>
            <p>You can’t start a private question here right now. You can still check your conversations or review your own question blocks.</p>
            <div class="mt-4 flex flex-wrap justify-center gap-3">
                <a class="em-btn primary" href="{{ route('messages.index', ['folder' => 'questions']) }}">My questions</a>
                <a class="em-btn" href="{{ route('messages.questions.blocks') }}">Manage blocked questions</a>
            </div>
        </section>
    </div>
</x-employer.layout>
