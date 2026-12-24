@if ($contactOptions && $contactOptions['eligible']->contains($profile->id))
    <button type="button" class="contact-trigger" data-contact-name="{{ $profile->display_name }}"
        data-contact-url="{{ route(request()->routeIs('employer.shortlists.*', 'employer.search.*') ? 'employer.contacts.store' : 'candidates.contact', $profile->handle) }}"
        aria-haspopup="dialog" aria-label="Contact {{ $profile->display_name }}">
        <flux:icon.paper-airplane class="size-4"/> Contact
    </button>
@endif
