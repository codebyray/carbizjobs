<x-employer.layout title="Action center">
    <div class="em-heading">
        <div>
            <h1>Action center</h1>
            <p>Offers and interview times that expire within 48 hours appear first.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('candidate.applications.index') }}"><flux:icon.clipboard-document-list class="size-4"/> Private tracker</a>
            <a class="em-btn primary" href="{{ route('candidate.submissions.index') }}"><flux:icon.inbox class="size-4"/> Submissions</a>
        </div>
    </div>
    <div data-live-list="candidate-actions">
        @include('candidate.actions.list')
    </div>
</x-employer.layout>
