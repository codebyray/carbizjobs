@php
    use App\Enums\ApplicationStatus;
    use App\Models\JobApplication;

    $editing = $application->exists;
    $today = now(JobApplication::TIMEZONE)->toDateString();
    $editable = ! $editing || auth()->user()->can('applications.own.update');
@endphp
<x-employer.layout title="Applications">
    <div class="em-editor">
        <a class="em-link" href="{{ route('candidate.applications.index') }}">← Application tracker</a>
        <div class="em-heading">
            <div>
                <h1>{{ $job?->title ?? ($application->label ?: 'Listing unavailable') }}</h1>
                @if ($job)
                    <p>{{ $kind === 'direct' ? $job->publicCompanyName() : $job->company_name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                    @if ($kind === 'partner')<small>via {{ $job->source->attribution ?: $job->source->name }}</small>@endif
                @elseif ($application->private_company)
                    <p>{{ $application->private_company }} · Outside job</p>
                @else
                    <p>This job is no longer on the board. Your private record is still available.</p>
                @endif
            </div>
            @if ($job)<a class="em-btn" href="{{ $job->publicUrl('saved') }}">View listing <flux:icon.arrow-up-right class="size-4"/></a>@endif
        </div>
        <form method="POST" action="{{ $editing ? route('candidate.applications.update', $application) : route('candidate.applications.store', [$kind, $job->id]) }}"
            x-data="{ status: @js(old('status', $application->status->value)) }">
            @csrf
            @if ($editing) @method('PATCH') @endif
            <fieldset class="em-card em-fields" @disabled(! $editable)>
                <div>
                    <h2>Application details</h2>
                    @if ($kind === 'partner' && $job?->isSample() && ! $job->previewOnly())
                        <p class="mt-2 text-sm">Sample partner job. Save a simulated application in your tracker. No information goes to an outside employer.</p>
                    @endif
                    <p class="mt-2 text-sm">Updates are private. Changing your status here won’t submit or withdraw an application.</p>
                </div>
                <div class="em-pair">
                    <label>Status
                        <select name="status" x-model="status" required>
                            @foreach (ApplicationStatus::cases() as $status)
                                <option value="{{ $status->value }}" @selected(old('status', $application->status->value) === $status->value)>{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label x-show="status !== 'saved'">Date applied
                        <input type="date" name="applied_on" max="{{ $today }}" value="{{ old('applied_on', $application->applied_on?->toDateString()) }}" :disabled="status === 'saved'">
                        <small x-show="status === 'applied'">Leave blank to use today’s date.</small>
                    </label>
                </div>
                <label>Priority
                    <select name="priority">
                        @foreach (JobApplication::PRIORITIES as $value => $name)
                            <option value="{{ $value }}" @selected(old('priority', $application->priority) === $value)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($application->private_company)
                    <label>Company<input name="private_company" value="{{ old('private_company', $application->private_company) }}" required maxlength="150"></label>
                @endif
                <label>{{ $application->private_company ? 'Job title' : 'Private label (optional)' }}
                    <input name="label" maxlength="150" value="{{ old('label', $application->label) }}" placeholder="e.g. Seattle parts team">
                    <small>Use a name you’ll recognize after the listing closes.</small>
                </label>
                <label>Private notes
                    <textarea name="notes" rows="5" maxlength="5000" placeholder="Contacts, interview details or next steps">{{ old('notes', $application->notes) }}</textarea>
                </label>
                <div class="application-reminder" x-show="!['archived', 'rejected'].includes(status)">
                    <label>Follow-up date
                        <input name="follow_up_on" type="date" value="{{ old('follow_up_on', $application->follow_up_on?->toDateString()) }}" :disabled="['archived', 'rejected'].includes(status)">
                    </label>
                    <p class="text-sm">Reminders start at 9 a.m. Eastern. Clear the date when you’re done or pick a new one. <a href="{{ route('notifications.preferences') }}" class="em-link">Delivery preferences</a></p>
                </div>
                <p class="text-sm" x-show="['archived', 'rejected'].includes(status)">Saving this status clears any scheduled follow-up.</p>
                @if ($editable)
                    <div class="em-row">
                        <button class="em-btn primary" type="submit">{{ $editing ? 'Save changes' : 'Add to tracker' }}</button>
                        <a class="em-btn" href="{{ route('candidate.applications.index') }}">Cancel</a>
                    </div>
                @endif
            </fieldset>
        </form>
        @if ($editing)
            @can('applications.own.withdraw')
                <form method="POST" action="{{ route('candidate.applications.destroy', $application) }}"
                    data-confirm="Remove this private entry, its notes and reminder? This cannot be undone. Any bookmark or Quick Apply receipt stays saved.">
                    @csrf @method('DELETE')
                    <button class="em-btn danger">Remove from tracker</button>
                </form>
            @endcan
        @endif
    </div>
</x-employer.layout>
