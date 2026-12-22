<x-employer.layout title="Review job offer">
    <div class="em-heading">
        <div><h1>Review your offer</h1><p>Check the letter and response deadline before sending.</p></div>
    </div>
    <div class="offer-grid">
        @include('offers.letter')
        <aside class="em-card em-fields">
            <h2><flux:icon.envelope class="size-5"/> Private delivery</h2>
            @include('offers.deadline')
            <p>Only you and {{ $letter->terms['candidate'] }} can open this letter. Notifications contain a link to sign in.</p>
            @if ($letter->previous)
                <p>Sending this version replaces the previous offer. Both of you can still read earlier versions.</p>
            @endif
            @foreach (['send', 'edit'] as $action)
                <form method="post" action="{{ request()->url() }}" class="iv-stack"
                    @if ($action === 'send') data-confirm="Send version {{ $letter->revision }} to {{ $letter->terms['candidate'] }} for {{ $letter->terms['title'] }}? They can accept or decline this offer." @endif>
                    @csrf
                    <input type="hidden" name="action" value="{{ $action }}">
                    @foreach ($fields as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    @if ($action === 'send')
                        <input type="hidden" name="signature" value="{{ $signature }}">
                        @if ($letter->terms['confidential'])
                            <label class="em-check flex items-start">
                                <input name="disclose" type="checkbox" required value="1">
                                This listing is confidential. I approve revealing {{ $letter->terms['company'] }} and my name to this candidate.
                            </label>
                        @endif
                        <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send offer</button>
                    @else
                        <button class="em-btn"><flux:icon.pencil-square class="size-4"/> Edit letter</button>
                    @endif
                </form>
            @endforeach
        </aside>
    </div>
</x-employer.layout>
