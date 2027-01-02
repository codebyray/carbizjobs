@if ($links)
    <section class="em-card">
        <header class="support-heading"><flux:icon.link class="size-5"/><h2>Related records</h2></header>
        <div class="em-fields">
            <p>Visible to authorized staff only. Linking a record keeps the original requester and access unchanged.</p>
            @foreach ($links as $type => $link)
                @php($fixed = ($type === 'user' && in_array($ticket->category, ['appeal', 'messaging_appeal'], true) && $ticket->related_user_id) || ($type === 'company' && in_array($ticket->category, ['dispute', 'impersonation'], true)))
                <div class="support-record" x-data="supportLookup(@js(route('admin.support.records', $type)))">
                    <div class="em-row">
                        <strong>{{ ucfirst($type) }}</strong>
                        @unless($fixed)<button class="em-btn compact ms-auto" type="button" @click="open = !open" :aria-expanded="open" x-text="open ? 'Cancel' : '{{ $link ? 'Change' : 'Link '.$type }}'"></button>@endunless
                    </div>
                    @if ($link)
                        <div class="em-row">
                            <a class="em-link" href="{{ $link['url'] }}">{{ $link['label'] }} ↗</a>
                            @unless($fixed)
                            <form method="POST" action="{{ route('admin.support.link', [$ticket, $type]) }}" data-confirm="Remove this link? The {{ $type }} record will stay intact.">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="revision" value="{{ $ticket->revision }}">
                                <input type="hidden" name="record" value="">
                                <button class="em-btn" type="submit" aria-label="Unlink {{ $type }}"><flux:icon.x-mark class="size-4"/> Unlink</button>
                            </form>
                            @endunless
                        </div>
                    @endif
                    <div x-show="open" x-cloak>
                        <form @submit.prevent="search" class="support-search">
                            <input type="search" aria-label="Find {{ $type }}" required maxlength="100" x-model="term" @input="clear"
                                placeholder="{{ match ($type) { 'user' => 'Name, exact email or ID', 'job' => 'Job title or ID', 'report' => 'Job report ID or reason', default => 'Company name or ID' } }}">
                            <button class="em-btn" type="submit" :disabled="busy" aria-label="Search {{ $type }} records"><flux:icon.magnifying-glass class="size-4"/></button>
                        </form>
                        <small role="status" x-text="message"></small>
                        <form method="POST" action="{{ route('admin.support.link', [$ticket, $type]) }}" data-confirm="Link the selected {{ $type }} to this ticket?">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="revision" value="{{ $ticket->revision }}">
                            <template x-for="record in matches" :key="record.id">
                                <button class="support-match" type="submit" name="record" :value="record.id">
                                    <flux:icon.link class="size-4 shrink-0"/><span x-text="record.label"></span>
                                </button>
                            </template>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
