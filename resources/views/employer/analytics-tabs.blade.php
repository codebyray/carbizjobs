@can('applications.own.view')
    @php
        $scope = ['company'=>$company?->id,'listing'=>$listing?->id];
        $reportParams = ($company && $company->status !== \App\Enums\EmployerStatus::Active) ? [] : $scope;
    @endphp
    <x-portal.report-tabs aria-label="Employer analytics">
        <a href="{{ route('employer.analytics', ($period ?? ['days'=>min(90,$days)]) + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $scope)) }}" @if (request()->routeIs('employer.analytics')) aria-current="page" @endif>Listing performance</a>
        <a href="{{ route('employer.analytics.recruiting', ['days'=>$days] + $reportParams) }}" @if (request()->routeIs('employer.analytics.recruiting')) aria-current="page" @endif>Recruiting</a>
        <a href="{{ route('employer.analytics.distribution', ['days'=>min(90, $days)] + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $reportParams)) }}" @if (request()->routeIs('employer.analytics.distribution')) aria-current="page" @endif>Distribution</a>
        <a href="{{ route('employer.analytics.discovery', ['days'=>min(90, $days)] + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $reportParams)) }}" @if (request()->routeIs('employer.analytics.discovery')) aria-current="page" @endif>Employer discovery</a>
        <a href="{{ route('employer.analytics.engagement', ['days'=>min(90, $days)] + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $reportParams)) }}" @if (request()->routeIs('employer.analytics.engagement')) aria-current="page" @endif>Engagement</a>
        <a href="{{ route('employer.analytics.screening', ['days'=>min(90, $days)] + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $reportParams)) }}" @if (request()->routeIs('employer.analytics.screening')) aria-current="page" @endif>Screening</a>
        <a href="{{ route('employer.analytics.workforce', ['days'=>min(90, $days)] + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $reportParams)) }}" @if (request()->routeIs('employer.analytics.workforce')) aria-current="page" @endif>Workforce</a>
        <a href="{{ route('employer.analytics.sourcing', ['days'=>$days] + (isset($company->user_id) && $company->user_id !== auth()->id() ? [] : $reportParams)) }}" @if (request()->routeIs('employer.analytics.sourcing')) aria-current="page" @endif>Sourcing</a>
        <a href="{{ route('employer.analytics.responsiveness', ['days'=>min(90, $days)] + ($company && $company->user_id !== auth()->id() ? [] : $reportParams)) }}" @if (request()->routeIs('employer.analytics.responsiveness')) aria-current="page" @endif>Responsiveness</a>
        @if (auth()->user()->can(['company.own.view','company.own.update']))
            <a href="{{ route('employer.analytics.reputation', ['company'=>($company?->user_id === auth()->id() && $reportParams ? $company->id : null)]) }}" @if (request()->routeIs('employer.analytics.reputation')) aria-current="page" @endif>Reputation</a>
        @endif
        @if (auth()->user()->can(\App\Models\HiringEvent::PERMISSIONS))
            <a href="{{ route('employer.analytics.events', ['days'=>$days, 'company'=>($company?->user_id === auth()->id() && $reportParams ? $company->id : null)]) }}" @if (request()->routeIs('employer.analytics.events')) aria-current="page" @endif>Events</a>
        @endif
    </x-portal.report-tabs>
@endcan
