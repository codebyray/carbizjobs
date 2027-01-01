@inject('selection', 'App\Services\ApplicantSelection')
<form id="applicant-comparison" class="em-card applicant-picker" method="POST" action="{{ route('employer.applicants.compare.update') }}">
    @csrf
    <div aria-live="polite" class="em-row">
        @include('employer.comparison.tray', ['items' => $selection->current(request())])
    </div>
</form>
