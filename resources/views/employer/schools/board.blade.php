@foreach ($boards as $kind => [$selected,$available])
    @php($jobs = $kind === 'jobs')
    <section class="em-card em-fields scroll-mt-24" id="{{ $kind }}">
        <div class="em-row justify-between">
            <h2>{{ $jobs ? 'Job opportunities' : 'Campus recruiting events' }}</h2>
            @if ($jobs)
                @can('jobs.own.create')
                    <a class="em-btn compact" href="{{ route('employer.listings.create',['company'=>$company->id]) }}">Post a job</a>
                @endcan
            @elseif (auth()->user()->can(\App\Models\HiringEvent::PERMISSIONS))
                <a class="em-btn compact" href="{{ route('employer.events.create',$company) }}">Create campus event</a>
            @endif
        </div>
        <p>{{ $jobs ? 'Choose live, non-confidential jobs from your school or partners. Applications go directly to the employer.' : 'Choose published events for your campus. Attendees register with the host on the event page.' }}</p>
        @foreach ($selected as $item)
            <form class="em-row justify-between border-t border-[var(--line)] pt-3" method="post" action="{{ route('employer.schools.feature',[$school,$kind]) }}" data-confirm="Remove {{ $item->title }} from the school page only.">
                @csrf @method('DELETE')
                <input type="hidden" name="item" value="{{ $item->id }}">
                <div>
                    <a class="em-link" href="{{ $item->publicUrl() }}">{{ $item->title }}</a>
                    <p>{{ $jobs ? $item->publicCompanyName() : $item->company->name.' · '.$item->schedule() }}</p>
                </div>
                <button class="em-btn compact">Remove from page</button>
            </form>
            @if ($jobs && $school->programs->isNotEmpty())
                <form method="post" class="grid gap-2" action="{{ route('employer.schools.feature',[$school,$kind]) }}" data-confirm="Update program alerts for {{ $item->title }}.">
                    @csrf
                    <input type="hidden" name="item" value="{{ $item->id }}">
                    @include('employer.schools.program-choice', ['selectedProgram'=>$programIds[$item->id] ?? null])
                    <div><button class="em-btn compact">Update program</button></div>
                </form>
            @endif
        @endforeach
        @if ($available->isNotEmpty())
            <form method="post" action="{{ route('employer.schools.feature',[$school,$kind]) }}" class="grid gap-3" data-confirm="Display this {{ $jobs ? 'job' : 'event' }} on the public school page.">
                @csrf
                <label>{{ $jobs ? 'Available jobs' : 'Upcoming events' }}
                    <select required name="item">
                        <option value="">Choose {{ $jobs ? 'a job' : 'an event' }}</option>
                        @foreach ($available as $item)
                            <option value="{{ $item->id }}">{{ $item->title }} · {{ $jobs ? $item->publicCompanyName().' · #'.$item->id : $item->company->name.' · '.$item->schedule() }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($jobs && $school->programs->isNotEmpty())
                    @include('employer.schools.program-choice', ['selectedProgram'=>null])
                @endif
                <div><button class="em-btn primary">{{ $jobs ? 'Feature job' : 'Feature event' }}</button></div>
            </form>
        @elseif ($selected->isEmpty())
            <p class="text-sm">No eligible {{ $kind }} yet. Publish one or accept an employer partnership to get started.</p>
        @endif
    </section>
@endforeach
