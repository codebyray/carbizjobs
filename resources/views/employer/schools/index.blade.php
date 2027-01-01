<x-employer.layout title="School partnerships">
    <div class="em-heading">
        <div><h1>School partnerships</h1><p>Connect with automotive programs or manage your school’s presence.</p></div>
        <a class="em-btn primary" href="{{ route('schools.index') }}"><flux:icon.academic-cap class="size-5"/> Browse schools</a>
    </div>
    @if (! $company)
        <section class="em-card em-empty">
            <h2>Start with an approved organization</h2>
            <p>Add your company or trade school and wait for approval before requesting a partnership or school verification.</p>
            <a class="em-btn primary" href="{{ route('employer.companies.index') }}">Manage companies</a>
        </section>
    @else
        <div class="grid min-w-0 gap-5 wrap-anywhere">
            @if ($companies->count() > 1)
                <form class="em-card em-fields" action="{{ route('employer.schools.index') }}">
                    @if ($target)<input type="hidden" name="school" value="{{ $target->id }}">@endif
                    <div class="em-row items-end">
                        <label class="grow">Organization
                            <select name="company">
                                @foreach ($companies as $option)
                                    <option value="{{ $option->id }}" @selected($option->is($company))>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="em-btn">Switch organization</button>
                    </div>
                </form>
            @endif
            @if ($target && $target->owner_id !== auth()->id() && ! $outgoing->whereIn('status',['pending','accepted'])->contains('trade_school_id',$target->id))
                <form class="em-card em-fields" method="post" action="{{ route('employer.schools.apply',$target) }}" data-confirm="{{ $company->name }} · Send this request to {{ $target->name }}.">
                    @csrf
                    <input type="hidden" name="company" value="{{ $company->id }}">
                    <h2>Partner with {{ $target->name }}</h2>
                    <p>If accepted, the school can feature {{ $company->name }}’s public jobs and recruiting events. Student records stay private.</p>
                    <label>Message to the school
                        <textarea required name="message" rows="4" minlength="15" maxlength="1000" placeholder="Describe your openings, campus visit or apprenticeship plans and how to reach you.">{{ old('message') }}</textarea>
                    </label>
                    <div><button class="em-btn primary">Send partnership request</button></div>
                </form>
            @endif
            @if ($school)
                <section class="em-card em-fields">
                    <div class="em-row justify-between">
                        <h2>{{ $company->name }}</h2>
                        <span class="em-badge {{ $live ? 'active' : $school->status }}">{{ $school->status === 'verified' && ! $live ? 'Resubmit profile' : ucfirst($school->status) }}</span>
                    </div>
                    @if ($school->feedback)<p>Review feedback · {{ $school->feedback }}</p>@endif
                    @if ($live)
                        <nav class="em-row" aria-label="School management">
                            <a class="em-btn primary" href="{{ $school->publicUrl() }}">View school page</a>
                            <a class="em-btn" href="#programs">Programs</a>
                            <a class="em-btn" href="#partners">Partners ({{ $incoming->where('status','pending')->count() }} pending)</a>
                            <a class="em-btn" href="#jobs">Jobs</a>
                            <a class="em-btn" href="#events">Campus events</a>
                        </nav>
                    @elseif ($school->status === 'pending')
                        <p>Your profile will be listed after verification. We’ll notify you when the review is complete.</p>
                    @endif
                </section>
                @include('employer.schools.links',['links'=>$incoming,'inbound'=>true])
                @if ($live)
                    @include('employer.schools.programs')
                    @include('employer.schools.board')
                @endif
            @endif
            @if (! $school || $outgoing->isNotEmpty())
                @include('employer.schools.links',['links'=>$outgoing,'inbound'=>false])
            @endif
            @if ($school?->status !== 'suspended')
                <details class="em-card em-fields" @if ($school?->status === 'declined' || $errors->hasAny(['evidence','summary','website','city','state_code','authorized'])) open @endif>
                    <summary class="cursor-pointer font-bold">{{ $school ? 'Edit school profile' : 'Represent a trade school? Request verification' }}</summary>
                    <form class="mt-4 grid gap-4" action="{{ route('employer.schools.submit',$company) }}" method="post" data-confirm="{{ $company->name }} · The school page will stay private until staff verify this submission.">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $school?->revision ?? 0 }}">
                        <p>List {{ $company->name }} in the automotive school directory. Editing a listed profile hides it until staff approve the changes.</p>
                        <div class="em-pair">
                            <label>Campus city<input required name="city" maxlength="100" value="{{ old('city',$school?->city ?? $company->city) }}"></label>
                            <label>State<select required name="state_code">
                                <option value="">Choose a state</option>
                                @foreach ($states as $code=>$name)
                                    <option value="{{ $code }}" @selected($code === old('state_code',$school?->state_code ?? $company->state_code))>{{ $name }}</option>
                                @endforeach
                            </select></label>
                        </div>
                        <label>Official school website<input type="url" required name="website" maxlength="500" value="{{ old('website',$school?->website ?? $company->website) }}"></label>
                        <label>Public overview<textarea required name="summary" rows="4" minlength="20" maxlength="1500">{{ old('summary',$school?->summary) }}</textarea></label>
                        <label>Verification details for staff only<textarea required name="evidence" rows="3" minlength="10" maxlength="1000" placeholder="Your role and a public staff directory page or school office contact. Do not include student information.">{{ old('evidence',$school?->evidence) }}</textarea></label>
                        <label class="em-check"><input required type="checkbox" name="authorized" value="1"> I am authorized to represent {{ $company->name }} and publish this information.</label>
                        <div><button class="em-btn primary">Submit for verification</button></div>
                    </form>
                </details>
            @endif
        </div>
    @endif
</x-employer.layout>
