@props(['companies', 'empty' => 'No matching companies.'])
<div class="em-card em-list">
    @forelse ($companies as $company)
        <a class="listing-line" href="{{ route('admin.companies.show', $company) }}">
            <x-employer.logo :company="$company"/>
            <div class="em-main">
                <strong>{{ $company->name }}</strong>
                <p>{{ $company->city ? $company->city.', '.$company->state_code.' · ' : '' }}Updated {{ $company->updated_at->diffForHumans() }}</p>
            </div>
            <span class="em-badge {{ $company->status->value }}">{{ ucfirst($company->status->value) }}</span>
            <flux:icon.chevron-right class="size-4"/>
        </a>
    @empty
        <p class="flex items-center gap-3 p-6"><flux:icon.check-circle class="size-5"/> {{ $empty }}</p>
    @endforelse
</div>
