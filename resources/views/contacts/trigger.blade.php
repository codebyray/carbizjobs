@if ($contactOptions && $contactOptions['eligible']->contains($profile->id))
    <button type="button" class="contact-trigger" data-contact-name="{{ $profile->display_name }}"
        data-origin="{{ $origin ?? \App\Services\SourcingAttribution::origin($profile->id) }}"
        data-contact-url="{{ route(request()->routeIs('employer.shortlists.*', 'employer.search.*') ? 'employer.contacts.store' : 'candidates.contact', $profile->handle) }}"
        @isset($suggestedJob) data-job="{{ $suggestedJob->id }}" @endisset
        aria-haspopup="dialog" aria-label="Contact {{ $profile->display_name }}">
        <flux:icon.paper-airplane class="size-4"/> Contact
    </button>
@endif
