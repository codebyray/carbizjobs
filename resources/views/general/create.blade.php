<x-employer.layout title="General application">
    <div class="em-editor">
        <a class="em-link" href="{{ $company->publicUrl() }}">← Back to career page</a>
        <div class="em-heading">
            <div class="em-row">
                <x-employer.logo :company="$company"/>
                <div class="min-w-0 wrap-anywhere">
                    <h1>General application</h1>
                    <p>{{ $company->name }} · For opportunities beyond the current listings</p>
                </div>
            </div>
        </div>
        <form method="post" action="{{ route('candidate.general.store', $company->profile_slug) }}">
            @csrf
            <input type="hidden" name="recipient" value="{{ App\Models\GeneralApplication::recipient($company, auth()->user()) }}">
            <section class="em-card em-fields">
                <h2>What are you looking for?</h2>
                <div class="em-pair">
                    <label>Department
                        <select name="department" required>
                            <option value="">Choose a department</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->slug }}" @selected(old('department') === $department->slug)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Preferred location
                        <input name="location" required maxlength="120" value="{{ old('location') }}" placeholder="City, state or remote">
                    </label>
                </div>
                <label>Positions of interest
                    <input name="positions" required maxlength="180" value="{{ old('positions') }}" placeholder="Service advisor, warranty administrator">
                </label>
                <label>Introduce yourself
                    <textarea name="introduction" required maxlength="2000" rows="5" placeholder="Share relevant experience, skills and availability.">{{ old('introduction') }}</textarea>
                    <small>Leave out sensitive information such as government ID numbers.</small>
                </label>
                @can('profile.own.view')
                    <label>Resume (optional)
                        <select name="resume">
                            <option value="">Send without a resume</option>
                            @foreach ($resumes as $resume)
                                <option value="{{ $resume->selectionKey() }}" @selected(old('resume') === $resume->selectionKey())>{{ $resume->label }} · {{ $resume->filename }}</option>
                            @endforeach
                        </select>
                        <small>Replacing or deleting this resume ends access to it here. Previously downloaded copies may remain.</small>
                    </label>
                    <a class="em-link" href="{{ route('candidate.resumes.index') }}" target="_blank" rel="noopener">Manage resumes ↗</a>
                @endcan
            </section>
            <section class="em-card em-fields">
                <h2>Review and share</h2>
                <p class="wrap-anywhere">{{ auth()->user()->name }} · {{ auth()->user()->email }}</p>
                <label class="em-check">
                    <input type="checkbox" name="consent" value="1" required>
                    I agree to share my name, email, answers and any selected resume with the owner of {{ $company->name }}. They may contact me about this application and download the resume.
                </label>
                <div>
                    <label class="em-check"><input type="checkbox" name="community" value="1">
                        Also join the {{ $company->name }} talent community (optional)
                    </label>
                    <small>The owner can save this application in private talent pools and contact you about future roles and hiring events until you leave. Your profile visibility and job alerts stay the same.</small>
                </div>
                <p class="text-sm">You can leave the community or withdraw from General applications. To apply to a specific opening, use that job’s application link.</p>
                <div class="em-row">
                    <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Send general application</button>
                    <a class="em-btn" href="{{ $company->publicUrl() }}">Cancel</a>
                </div>
            </section>
        </form>
    </div>
</x-employer.layout>
