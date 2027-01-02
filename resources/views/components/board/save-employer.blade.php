@props(['company', 'from', 'saved', 'filters' => [], 'portal' => false])
@if (auth()->user()?->hasVerifiedEmail() && auth()->user()->can(['candidate-portal', 'jobs.view', 'jobs.saved.view']))
    @if ($saved)
        <a class="em-link employer-saved" href="{{ route('candidate.employers.saved', ['company' => $company->id]) }}"
           aria-label="Edit private note for {{ $company->name }}">
            <flux:icon.bookmark variant="solid" class="size-4"/> Saved
        </a>
    @else
        @can('jobs.saved.create')
            <form method="POST" action="{{ route('candidate.employers.save', $company) }}">
                @csrf @method('PUT')
                <input type="hidden" name="from" value="{{ $from }}">
                @foreach ($filters as $key => $value)
                    @foreach (Arr::wrap($value) as $item)
                        <input type="hidden" name="{{ $key }}{{ is_array($value) ? '[]' : '' }}" value="{{ $item }}">
                    @endforeach
                @endforeach
                <button class="{{ $portal ? 'em-btn compact primary' : 'company-compare solid-secondary compare-toggle' }}"
                        aria-label="Save {{ $company->name }} privately">
                    <flux:icon.bookmark class="size-4"/> {{ $portal ? 'Save employer' : 'Save' }}
                </button>
            </form>
        @endcan
    @endif
@endif
