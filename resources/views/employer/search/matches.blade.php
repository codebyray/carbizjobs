@php($inviteTargets = \App\Models\JobInvitation::targets(auth()->user(), $profiles->pluck('id')->all()))
<x-employer.layout title="Candidate search alert">
    <div class="em-heading">
        <div>
            <h1>{{ $saved->name }}</h1>
            <p>{{ $company->name }} · New or updated candidates from this alert who still match your search.</p>
        </div>
        <a class="em-btn primary" href="{{ route('employer.search.index', ['company' => $company->id] + $saved->filters) }}">View full search</a>
    </div>
    <section class="portal-section">
        <header class="portal-section-title"><h2>Available matches <span class="shortlist-count">{{ $profiles->total() }}</span></h2></header>
        @forelse ($profiles as $profile)
            @include('employer.search.profile', ['bulk' => false])
        @empty
            <div class="em-empty">
                <h2>No matches left in this alert</h2>
                <p>Profiles can change or move to a newer alert. Open the full search to see current matches.</p>
            </div>
        @endforelse
    </section>
    {{ $profiles->links() }}
    <template id="board-toast"><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
    <template id="board-error-toast"><x-portal-toast error><span data-toast-text></span></x-portal-toast></template>
    @include('contacts.composer')
</x-employer.layout>
