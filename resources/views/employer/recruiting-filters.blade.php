<form class="em-card recruiting-filters" method="get" action="{{ route($reportRoute) }}" x-data="{ company: '{{ $company?->id }}' }">
    <input type="hidden" name="days" value="{{ $days }}">
    @isset($by)<input type="hidden" name="by" value="{{ $by }}">@endisset
    <label>Company
        <select name="company" x-model="company" @change="$refs.position.value = ''">
            @unless ($singleCompany ?? false)<option value="">All companies</option>@endunless
            @foreach ($companies as $option)
                <option value="{{ $option->id }}" @selected($option->is($company))>{{ $option->name }}</option>
            @endforeach
        </select>
    </label>
    <label>Position
        <select name="listing" x-ref="position">
            <option value="">All positions</option>
            @foreach ($jobs as $job)
                <option value="{{ $job->id }}" :disabled="company && company !== '{{ $job->employer_id }}'" x-show="!company || company === '{{ $job->employer_id }}'" @selected($job->is($listing))>{{ $job->title }} · {{ $companies[$job->employer_id]->name }} · #{{ $job->id }}</option>
            @endforeach
        </select>
    </label>
    <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
    <a class="em-link" href="{{ route($reportRoute,['days'=>$days]) }}">Reset</a>
</form>
