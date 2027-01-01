@php
    use App\Models\CandidateProfile;
    use App\Models\ProfileReport;
    $kind = $case->portfolio_project_id ? 'project' : 'profile';
@endphp
<header>
    <span class="user-avatar"><flux:icon.shield-check class="size-5"/></span>
    <h2 id="profile-review-title">Review {{ $kind }} · #{{ $case->id }}</h2>
    <button type="button" aria-label="Close" data-cancel><flux:icon.x-mark class="size-5"/></button>
</header>
<div class="dialog-content">
    <div class="dialog-account">
        <strong>{{ ProfileReport::PARTS[$case->part] }} · {{ ProfileReport::reasons((bool) $case->portfolio_project_id)[$case->reason] }}</strong>
        <p class="whitespace-pre-line">{{ $case->details ?? 'No additional details.' }}</p>
    </div>
    @if ($case->requested_at)
        <div>
            <strong>Last correction request</strong>
            <p class="whitespace-pre-line">{{ $case->instructions->message }}</p>
            @if ($case->submitted_at)
                <strong>Candidate response</strong>
                <p class="whitespace-pre-line">{{ $case->events()->first()->message ?? 'Changes submitted for review.' }}</p>
            @endif
        </div>
    @endif
    @if (!$case->inspectable())
        <p>{{ $item ? 'The candidate made this content private.' : 'The project was removed.' }}</p>
    @else
        <div>
            <strong>Current {{ $kind }} · Version {{ $item->revision }}</strong>
            @if ($item->revision !== $case->revision)<p>Changed since reported. Review the current version before deciding.</p>@endif
            @if ($case->hidden_at)<p>This {{ $kind }} is on hold.</p>@endif
        </div>
        @if ($case->portfolio_project_id)
            <div>
                <strong>{{ $item->title }}</strong>
                <p class="whitespace-pre-line">{{ $item->details['description'] ?? '' }}</p>
                <p class="whitespace-pre-line">{{ $item->details['result'] ?? '' }}</p>
                <p>{{ implode(' · ', array_filter([$item->details['completed'] ?? null, ...($item->details['tools'] ?? []), ...($item->details['skills'] ?? [])])) }}</p>
            </div>
        @else
            <div>
                <strong>{{ $item->display_name }} · {{ '@'.$item->handle }}</strong>
                <p>{{ $item->headline }} · {{ $item->location() }}</p>
                <p class="whitespace-pre-line">{{ $item->intro }}</p>
                @foreach (CandidateProfile::SECTIONS + ['website'=>'Website', 'training_program'=>'Program', 'practical_skills'=>'Practical skills'] as $key => $label)
                    @if ($item->$key)<p class="whitespace-pre-line"><strong>{{ $label }}</strong> · {{ $item->$key }}</p>@endif
                @endforeach
                @if ($item->show_school && $item->school_name)<p>{{ $item->school_name }}</p>@endif
                @foreach ($item->certifications()->forDisplay(true)->get() as $cert)
                    <p>{{ $cert->shared_label }} · {{ $cert->document_reviewed ? 'Document reviewed' : 'Self-reported' }}</p>
                @endforeach
                @foreach ($item->experience ?? [] as $job)
                    @if ($job['visible'] ?? false)
                        <p><strong>{{ $job['title'] }}</strong> {{ ($job['show_company'] ?? false) ? ($job['company'] ?? '') : '' }} {{ $job['period'] ?? '' }}</p>
                        <p>{{ $job['description'] ?? '' }}</p>
                    @endif
                @endforeach
            </div>
        @endif
        @foreach ($photos as $field => $url)
            <figure>
                <figcaption class="mb-2 font-semibold">{{ ProfileReport::PARTS[$field] ?? 'Profile photo' }} {{ $case->part === $field ? '· Reported' : '' }}</figcaption>
                <img class="max-h-80 w-full rounded-lg object-contain" alt="{{ ProfileReport::PARTS[$field] ?? 'Profile photo' }}" src="{{ $url }}">
            </figure>
        @endforeach
    @endif
</div>
@if ($case->activeDispute)
    <footer><a class="em-btn primary" href="{{ route('admin.disputes.index', ['case' => $case->activeDispute->id]) }}">Review dispute #{{ $case->activeDispute->id }}</a></footer>
@else
    <form method="POST" action="{{ route('admin.profile-reports.review', $case) }}" data-confirm="Confirm this moderation decision?">
        @csrf @method('PATCH')
        <input type="hidden" name="version" value="{{ $case->version }}">
        @if ($item)<input type="hidden" name="revision" value="{{ $item->revision }}">@endif
        <div class="dialog-content">
            @if ($case->inspectable())
                <label>Corrections for the candidate
                    <textarea name="message" rows="3" minlength="5" maxlength="1000" placeholder="Describe what to change. Leave out reporter details."></textarea>
                </label>
                <p>Required when requesting changes or hiding content. Only those actions send these instructions.</p>
            @endif
            @if ($case->requested_at && $case->inspectable())
                <label class="em-check">
                    <input type="checkbox" name="violation_confirmed" value="1">
                    Confirm a policy violation when closing this review
                </label>
                <p>Use only for a confirmed violation. Add a staff note explaining the finding. This does not restrict the account.</p>
            @endif
            <label>Private staff note
                <textarea name="note" rows="2" maxlength="1000" placeholder="Record the reason for your decision."></textarea>
            </label>
        </div>
        <footer>
            @if ($case->inspectable())
                <button class="em-btn primary" name="action" value="request" data-decision="Send these corrections to the candidate and keep the current visibility?">Request changes</button>
                @unless ($case->hidden_at)
                    <button class="em-btn danger" name="action" value="hide" data-decision="Hide this {{ $kind }} from visitors and employers until a moderator restores it and send the correction request?">Hide {{ $kind }}</button>
                @endunless
            @endif
            @if ($case->hidden_at && $item)
                <button class="em-btn primary" name="action" value="restore" data-decision="Lift the hold and close this report? The candidate’s current privacy settings will apply.">Lift hold</button>
            @else
                <button class="em-btn" name="action" value="close" data-decision="Close this report without changing visibility?">Close report</button>
            @endif
        </footer>
    </form>
@endif
