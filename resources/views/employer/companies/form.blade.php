@php
    $quality = App\Support\EmployerQuality::company($company);
    $posting = (bool) old('posting', request()->boolean('posting') || ($guided && ! $company->exists));
    $title = $company->exists ? 'Edit company' : 'Add your company';
@endphp
<x-employer.layout :title="$title">
    <div class="em-editor" @if ($guided) x-data="postingGuide(@js($errors->any()), @js(['Public profile', 'Working here', 'Private contact']))" @invalid.capture="revealInvalid($event)" @submit="submitStep($event)" @hashchange.window="followAnchor()" @endif>
        @if ($guided)
            <a class="em-link" href="{{ route('employer.listings.index') }}">← Job listings</a>
        @else
            <a class="em-link" href="{{ route('employer.companies.index') }}">← Companies</a>
        @endif
        <div class="em-heading"><div>
            <h1>{{ $title }}</h1>
            <p>{{ $posting ? 'Set up a company profile once, then create your first free job listing.' : 'Use this profile across your job listings.' }}</p>
        </div></div>
        @if ($guided)
            <x-employer.setup-guide :step="1" />
        @endif
        <form x-data="qualityMeter(@js($quality->checks))" @input.debounce.100ms="updateQuality()" @change="updateQuality()"
              method="POST" enctype="multipart/form-data" action="{{ $company->exists ? route('employer.companies.update', $company) : route('employer.companies.store') }}">
            @csrf
            @if ($company->exists) @method('PUT') @endif
            <input name="posting" type="hidden" value="{{ (int) $posting }}">
            @if ($posting && is_string($key = old('template', request()->query('template'))))
                <input type="hidden" name="template" value="{{ $key }}">
            @endif
            <x-employer.quality :quality="$quality" title="Profile completeness" live/>
            <section id="profile" class="em-card em-fields">
                @if ($company->status->value === 'rejected')
                    <div class="message error">{{ $company->latestReview?->notes ?? 'Revise your company profile before resubmitting.' }}</div>
                @elseif ($company->status->value === 'active')
                    <div class="message">Changing the name, logo, cover photo or website sends the company back for approval. Its profile and listings will be hidden during review. Listing and upgrade dates stay the same.</div>
                @endif
                <div>
                    <h2>Public profile</h2>
                    <p>Approved profiles appear with your live, non-confidential jobs. You can also keep your page public between openings.</p>
                    @if ($company->exists)
                        <a class="em-link" href="{{ route('employer.companies.careers', $company) }}">Career page settings, locations and media →</a>
                    @endif
                </div>
                @if ($guided)
                    <p class="setup-tip">Only the company name is required. Use the name on your sign or website. You can add photos later.</p>
                @endif
                <label>Company name<input name="name" maxlength="150" required value="{{ old('name', $company->name) }}" autocomplete="organization" placeholder="Dealership or shop name"></label>
                <label>Business type (optional)
                    <select name="business_type">
                        <option value="">Not specified</option>
                        @foreach (\App\Enums\BusinessType::cases() as $type)
                            <option value="{{ $type->value }}" @selected(old('business_type', $company->business_type?->value) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    <small>Helps candidates filter the company directory. You can leave this blank and still appear in searches.</small>
                </label>
                <label id="website">Website (optional)<input type="url" name="website" value="{{ old('website', $company->website) }}" placeholder="https://example.com"></label>
                @if ($company->logo_path)
                    <div class="em-row"><x-employer.logo :company="$company"/><label class="em-check"><input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo'))> Remove current logo</label></div>
                @endif
                <label id="logo">Logo (optional)<input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
                    <small>PNG, JPG or WebP up to 2 MB. Square images work best.</small>
                </label>
                @if ($company->cover_path)
                    <div>
                        <img class="mb-3 aspect-[4/1] w-full rounded-lg object-cover" src="{{ $company->coverUrl() }}" alt="Current company cover">
                        <label class="em-check"><input type="checkbox" name="remove_cover" value="1" @checked(old('remove_cover'))> Remove current cover</label>
                    </div>
                @endif
                <label id="cover">Cover photo (optional)<input type="file" name="cover" accept="image/png,image/jpeg,image/webp">
                    <small>Choose a wide PNG, JPG or WebP up to 4 MB. Use at least 800 × 240 pixels. Keep the subject near the center.</small>
                </label>
                <div id="profile-location"><x-employer.zip :model="$company"/></div>
                <small>Only the city and state appear on your profile. Keep private contact information out of the text and photos.</small>
            </section>
            <section class="em-card em-fields">
                <h2>Working here</h2>
                @if ($guided)
                    <p class="setup-tip">Give candidates a feel for a shift at your shop. Mention the vehicles you service, team size and training opportunities. You can add these details later.</p>
                @endif
                <label id="about">About the company (optional)<textarea name="description" rows="3" maxlength="3000">{{ old('description', $company->description) }}</textarea>
                    <small x-text="wordHint('description')"></small>
                </label>
                <label id="culture">Workplace culture (optional)
                    <textarea name="culture" rows="4" maxlength="2000" placeholder="How does your team work together? What training or career paths do you offer?">{{ old('culture', $company->culture) }}</textarea>
                </label>
                <label id="benefits">Benefits (optional)
                    <textarea name="benefits" rows="4" maxlength="1500" placeholder="Paid ASE training&#10;Tool allowance&#10;Health and dental coverage">{{ old('benefits', $company->benefits) }}</textarea>
                    <small>List one benefit per line.</small>
                </label>
            </section>
            <section class="em-card em-fields">
                <div>
                    <h2>Private contact details</h2>
                    <p>Only your account and the review team can see these fields.</p>
                </div>
                <div class="em-pair">
                    <label>Phone (optional)<input type="tel" name="phone" maxlength="30" value="{{ old('phone', $company->phone) }}"></label>
                    <label>Address (optional)<input name="address" maxlength="255" value="{{ old('address', $company->address) }}"></label>
                </div>
            </section>
            <div class="em-row setup-controls">
                @if ($guided)
                    <x-employer.setup-controls/>
                @endif
                <button @if ($guided) :hidden="!all && !last" @endif type="submit" class="em-btn primary">{{ $company->status->value === 'rejected' ? 'Resubmit company for review' : ($posting ? 'Save and continue to job' : 'Save company') }}</button>
                <a class="quality-back" href="#quality" @click="$refs.quality.open = true">Profile completeness <b x-text="score + '%'">{{ $quality->score }}%</b> ↑</a>
            </div>
        </form>
    </div>
</x-employer.layout>
