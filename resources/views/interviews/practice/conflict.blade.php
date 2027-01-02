<x-employer.layout title="Interview practice">
    <section class="em-editor em-card em-fields" role="alert">
        <h1>This session changed</h1>
        <p>Another tab has already saved changes. Copy your unsaved text before returning to the session.</p>
        <label>Your answer<textarea rows="6" readonly>{{ $data['answer'] }}</textarea></label>
        <label>What to improve<textarea rows="3" readonly>{{ $data['reflection'] }}</textarea></label>
        <a class="em-btn primary" href="{{ route('interviews.practice.show', $practice) }}">View saved session</a>
    </section>
</x-employer.layout>
