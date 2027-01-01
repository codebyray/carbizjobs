@php
    $name = $item->displayName();
    $profile = $item->profile;
    $general = $item->generalApplication;
    $url = $profile?->url() ?? ($general ? route('employer.general.show', $general) : route('employer.applicants.record', $item->application_submission_id));
@endphp
<article class="shortlist-entry wrap-anywhere" x-data>
    <span class="shortlist-initials">{{ $profile?->initials() ?? Str::upper(Str::substr($name, 0, 1)) }}</span>
    <div class="min-w-0">
        <h3><a class="em-link" href="{{ $url }}">{{ $name }}</a></h3>
        @if ($profile)
            <p>Prospect · {{ $profile->headline }}</p>
            <small>{{ $profile->location() }}</small>
        @elseif ($general)
            <p>Talent community · {{ $general->applicant['positions'] }}</p>
            <small>Only visible to the company owner</small>
        @else
            <p>Applicant · {{ $item->submission->job_title }}</p>
            <small>Restricted to application readers</small>
        @endif
        <x-employer.portfolio-link :count="$profile?->portfolio_projects_count ?? $item->submission?->portfolio_projects_count ?? 0" :url="$url"/>
        @if ($item->tags)
            <div class="shortlist-tags">
                @foreach ($item->tags as $tag)
                    <a href="{{ route('employer.pools.index', $selection + ['tag' => $tag]) }}">{{ $tag }}</a>
                @endforeach
            </div>
        @endif
        @if (filled($item->note))
            <div class="shortlist-note"><flux:icon.chat-bubble-left class="size-4 shrink-0"/><p class="whitespace-pre-line">{{ $item->note }}</p></div>
        @endif
        <small class="mt-2 block">Updated {{ $item->updated_at->diffForHumans() }} by {{ $item->editor?->name ?? 'a former teammate' }}</small>
    </div>
    <div class="shortlist-actions">
        <a class="em-btn compact primary" href="{{ $url }}"><flux:icon.identification class="size-4"/> {{ $profile ? 'View profile' : ($general ? 'General application' : 'Candidate record') }}</a>
        <x-employer.invite-button :profile="$profile" :targets="$inviteTargets" :company-id="$company->id" :pool-id="$pool->id"/>
        @if ($edit)
            <button type="button" class="em-btn compact" @click="$refs.details.showModal()"><flux:icon.pencil-square class="size-4"/> Tags &amp; note</button>
            <form method="post" action="{{ route('employer.pools.remove', [$company, $item]) }}" data-confirm="Remove {{ $name }} and their tags and note from {{ $pool->name }} for everyone on the team?">
                @csrf @method('DELETE')
                <input type="hidden" name="revision" value="{{ $item->revision }}">
                <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Remove</button>
            </form>
        @endif
    </div>
    @if ($edit)
        <dialog class="account-dialog" x-ref="details" aria-label="Edit tags and note" @close="$el.querySelector('form').reset()">
            <form method="post" action="{{ route('employer.pools.update', [$company, $item]) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $item->revision }}">
                <header>
                    <h2>{{ $name }}</h2>
                    <button type="button" aria-label="Close" @click="$refs.details.close()"><flux:icon.x-mark class="size-5"/></button>
                </header>
                <div class="dialog-content em-fields">@include('employer.pools.fields')</div>
                <footer>
                    <button type="button" class="em-btn" @click="$refs.details.close()">Cancel</button>
                    <button class="em-btn primary">Save changes</button>
                </footer>
            </form>
        </dialog>
    @endif
</article>
