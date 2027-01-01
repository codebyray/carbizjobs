<dialog id="pipeline-add" class="account-dialog pipeline-dialog" aria-labelledby="pipeline-add-title" @if ($selected) data-open-on-load @endif>
    <header>
        <span class="user-avatar"><flux:icon.view-columns class="size-5"/></span>
        <h2 id="pipeline-add-title">Add candidate</h2>
        <button type="button" aria-label="Close" data-close><flux:icon.x-mark class="size-5"/></button>
    </header>
    @if ($openings->isEmpty() || $candidates->isEmpty())
        <div class="dialog-content">
            @if ($openings->isEmpty())
                <p>You need a live position at an approved company to start recruiting.</p>
                <a class="em-btn primary" href="{{ route('employer.listings.index') }}">Manage listings</a>
            @endif
            @if ($candidates->isEmpty())
                <p>Save a candidate or send a contact request to add someone to your pipeline.</p>
                <a class="em-btn" href="{{ route('employer.shortlists.index') }}">Candidate shortlists</a>
            @endif
        </div>
    @else
        <form method="post" action="{{ route('employer.pipeline.store') }}">
            @csrf
            <input type="hidden" name="view" value="{{ $view }}">
            <div class="dialog-content">
                <label>Candidate
                    <select name="candidate_profile_id" required>
                        <option value="">Choose a saved candidate or active contact</option>
                        @foreach ($candidates as $profile)
                            <option value="{{ $profile->id }}" @selected($profile->id == $selected)>{{ $profile->display_name }} · {{ '@'.$profile->handle }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Position
                    <select name="job_listing_id" required>
                        <option value="">Choose a live position</option>
                        @foreach ($jobs->whereIn('id', $openings)->groupBy('employer_id') as $companyId => $positions)
                            <optgroup label="{{ $companies->find($companyId)->name }}">
                                @foreach ($positions as $job)
                                    <option value="{{ $job->id }}" @selected($job->id == ($filters['listing'] ?? null))>{{ $job->title }} · {{ $job->city ?: 'Remote' }} · #{{ $job->id }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </label>
                <label>Starting stage
                    <select name="stage">
                        @foreach (\App\Enums\HiringStage::cases() as $stage)
                            <option value="{{ $stage->value }}">{{ $stage->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Private note (optional)
                    <textarea name="note" rows="3" maxlength="3000" placeholder="What makes this person a fit for this role?"></textarea>
                </label>
                <p class="dialog-help">The company’s hiring team can see this candidate. Your private note stays visible only to you.</p>
                <div role="alert" hidden></div>
            </div>
            <footer>
                <button type="button" class="em-btn" data-close>Cancel</button>
                <button class="em-btn primary" type="submit">Add to pipeline</button>
            </footer>
        </form>
    @endif
</dialog>
