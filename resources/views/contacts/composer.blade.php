@if ($contactOptions)
    @if (request()->routeIs('employer.shortlists.*', 'employer.pipeline.record', 'employer.applicants.record'))
        <template id="board-toast"><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
    @endif
    <dialog class="contact-dialog" id="contact-dialog" aria-labelledby="contact-heading">
        <form method="POST">
            @csrf
            <header>
                <h2 id="contact-heading">Contact <span data-recipient></span></h2>
                <button type="button" data-dismiss aria-label="Close"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div class="contact-fields">
                <p>Introduce yourself and explain why you’re interested. Acceptance lets you discuss other jobs at this company too. The candidate can decline or block the request.</p>
                <label>Company
                    <select name="employer_id" required>
                        @foreach ($contactOptions['companies'] as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Job listing (optional)
                    <select name="job_listing_id">
                        <option value="">No listing attached</option>
                        @foreach ($contactOptions['companies'] as $company)
                            @foreach ($company->publicOpenings as $job)
                                <option value="{{ $job->id }}" data-company="{{ $company->id }}">{{ $job->title }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</option>
                            @endforeach
                        @endforeach
                    </select>
                </label>
                @if ($contactOptions['companies']->contains(fn ($company) => $company->authorizedRecruiters->isNotEmpty()))
                    <label>Recruiting contact (optional)
                        <select name="recruiter_profile_id">
                            <option value="">Company owner only</option>
                            @foreach ($contactOptions['companies'] as $company)
                                @foreach ($company->authorizedRecruiters as $person)
                                    <option value="{{ $person->id }}" data-company="{{ $company->id }}">{{ $person->name }} · {{ $person->title }}</option>
                                @endforeach
                            @endforeach
                        </select>
                        <small>The candidate sees this recruiter’s profile. Only you can read and reply to messages.</small>
                    </label>
                @endif
                <label>Introduction
                    <textarea name="introduction" rows="5" required minlength="20" maxlength="1500"
                        placeholder="Tell them about the opportunity and what stood out in their profile."></textarea>
                </label>
                <p>20–1,500 characters. Leave out phone numbers, email addresses and links. Only visible job listings can be attached.</p>
                <div role="alert" hidden></div>
            </div>
            <footer>
                <button type="button" data-dismiss>Cancel</button>
                <button class="send" type="submit"><flux:icon.paper-airplane class="size-4"/> Send request</button>
            </footer>
        </form>
    </dialog>
@endif
