<section class="em-card em-fields scroll-mt-24" id="{{ $inbound ? 'partners' : 'requests' }}">
    <h2>{{ $inbound ? 'Employer partners' : $company->name.' · School requests' }}</h2>
    @forelse ($links as $link)
        @php($name = $inbound ? $link->company->name : $link->school->name)
        <article class="grid gap-3 border-t border-[var(--line)] pt-4">
            <div class="em-row justify-between">
                <strong>{{ $name }}</strong>
                <span class="em-badge {{ $link->status === 'accepted' ? 'active' : $link->status }}">{{ ucfirst($link->status) }}</span>
            </div>
            <p class="whitespace-pre-line">{{ $link->message }}</p>
            @if ($link->status === 'accepted' || ($link->status === 'pending' && (! $inbound || $live)))
                <form class="em-row" method="post" action="{{ route('employer.schools.decide',[$link->trade_school_id,$link]) }}"
                    data-confirm="{{ $name }} · {{ $link->status === 'accepted' ? 'This removes the partner’s jobs and events from the school page.' : 'The other organization will be notified.' }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $link->revision }}">
                    @if ($link->status === 'accepted')
                        <button class="em-btn compact danger" name="decision" value="ended">End partnership</button>
                    @elseif ($inbound)
                        <button class="em-btn compact primary" name="decision" value="accepted">Accept request</button>
                        <button class="em-btn compact" name="decision" value="declined">Decline request</button>
                    @else
                        <button class="em-btn compact" name="decision" value="withdrawn">Withdraw request</button>
                    @endif
                </form>
            @endif
        </article>
    @empty
        <p>{{ $inbound ? 'Employer requests will appear here. Accept a partner to feature their public jobs and events.' : 'Choose a verified school in the directory and select Request partnership to introduce your company.' }}</p>
    @endforelse
</section>
