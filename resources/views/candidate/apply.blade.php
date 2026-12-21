<x-employer.layout title="Apply for a job">
    <div class="em-editor">
        <a class="em-link" href="{{ $job->publicUrl() }}">← Back to listing</a>
        <div class="em-heading">
            <div>
                <div class="em-kicker">Apply on Car Business Jobs</div>
                <h1>{{ $job->title }}</h1>
                <p>{{ $job->publicCompanyName() }} · {{ $job->workplace === \App\Enums\Workplace::Remote ? 'Remote' : $job->city.', '.$job->state_code }}</p>
            </div>
        </div>
        <form method="POST" action="{{ route('candidate.submissions.store', $job->id) }}" class="em-card em-fields"
            data-confirm="Send your name, email and experience to {{ $job->publicCompanyName() }} for {{ $job->title }}? You can apply once to this listing.">
            @csrf
            <input type="hidden" name="published_at" value="{{ $job->published_at->timestamp }}">
            <h2>What the employer will receive</h2>
            <div class="em-pair">
                <div><p>Name</p><strong>{{ $user->name }}</strong></div>
                <div><p>Verified email</p><strong>{{ $user->email }}</strong></div>
            </div>
            <label>Relevant experience
                <textarea name="experience" rows="6" required maxlength="2000" placeholder="Describe the skills and experience you bring to this role.">{{ old('experience') }}</textarea>
                <small>Up to 2,000 characters. Leave out sensitive personal information.</small>
            </label>
            <p>Your professional profile, saved jobs and private tracker notes stay private. The employer can contact you by email.</p>
            <label class="em-row em-check">
                <input type="checkbox" name="consent" value="1" required>
                <span>I agree to share the information above with {{ $job->is_confidential ? 'this confidential employer' : $job->publicCompanyName() }}.</span>
            </label>
            <div class="em-row">
                <button type="submit" class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Submit application</button>
                <a href="{{ $job->publicUrl() }}" class="em-btn">Cancel</a>
            </div>
        </form>
    </div>
</x-employer.layout>
