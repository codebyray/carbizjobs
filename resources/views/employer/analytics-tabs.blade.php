@can('applications.own.view')
    @php
        $scope = ['company'=>$company?->id,'listing'=>$listing?->id];
        $reportParams = ($company && $company->status !== \App\Enums\EmployerStatus::Active) ? [] : $scope;
    @endphp
    <nav class="em-tabs" aria-label="Employer analytics">
        <a href="{{ route('employer.analytics', ($period ?? ['days'=>min(90,$days)]) + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $scope)) }}" @if (request()->routeIs('employer.analytics')) aria-current="page" @endif>Listing performance</a>
        <a href="{{ route('employer.analytics.recruiting', ['days'=>$days] + $reportParams) }}" @if (request()->routeIs('employer.analytics.recruiting')) aria-current="page" @endif>Recruiting</a>
    </nav>
@endcan
