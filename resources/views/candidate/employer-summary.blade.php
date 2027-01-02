@php($profileUrl = $company->publicUrl().(isset($discoverySource) ? '?via='.$discoverySource : ''))
<div class="em-row">
    <x-employer.logo :company="$company"/>
    <div class="em-main">
        <h2><a href="{{ $profileUrl }}">{{ $company->name }}</a></h2>
        @if ($company->is_business_verified)<x-business-badge/>@endif
        <p>
            @if ($company->business_type){{ $company->business_type->label() }} · @endif
            <a class="em-link" href="{{ $profileUrl }}#openings">{{ $company->public_openings_count }} open {{ Str::plural('job', $company->public_openings_count) }}</a>
        </p>
    </div>
</div>
