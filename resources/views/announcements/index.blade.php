<x-employer.layout title="Announcements">
    <div class="em-editor">
        <div class="em-heading">
            <div>
                <h1>Announcements</h1>
                <p>Current updates from Car Business Jobs. Read announcements stay here until they expire or are removed.</p>
            </div>
        </div>
        <div data-live-list="announcements">
            @include('announcements.list')
        </div>
    </div>
</x-employer.layout>
