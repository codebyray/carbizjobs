@php
    $posting = old('posting', request()->boolean('posting'));
    $title = $company->exists ? 'Edit company' : 'Add your company';
@endphp
<x-employer.layout :title="$title">
    <div class="em-editor">
        <a class="em-link" href="{{ route('employer.companies.index') }}">← Companies</a>
        <div class="em-heading"><div>
            <h1>{{ $title }}</h1>
            <p>{{ $posting ? 'Set up a company profile once, then create your first free job listing.' : 'Use this profile across your job listings.' }}</p>
        </div></div>
        <form method="POST" enctype="multipart/form-data" action="{{ $company->exists ? route('employer.companies.update', $company) : route('employer.companies.store') }}">
            @csrf
            @if ($company->exists) @method('PUT') @endif
            <input name="posting" type="hidden" value="{{ (int) $posting }}">
            <section class="em-card em-fields">
                @if ($company->status->value === 'rejected')
                    <div class="message error">{{ $company->latestReview?->notes ?? 'Revise your company profile before resubmitting.' }}</div>
                @elseif ($company->status->value === 'active')
                    <div class="message">Changing the company name or logo hides this company’s listings until the new branding is approved.</div>
                @endif
                <label>Company name<input name="name" maxlength="150" required value="{{ old('name', $company->name) }}" autocomplete="organization" placeholder="Dealership or shop name"></label>
                <label>Website (optional)<input type="url" name="website" value="{{ old('website', $company->website) }}" placeholder="https://example.com"></label>
                @if ($company->logo_path)
                    <div class="em-row"><x-employer.logo :company="$company"/><label class="em-check"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label></div>
                @endif
                <label>Logo (optional)<input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
                    <small>PNG, JPG or WebP up to 2 MB. Square images work best.</small>
                </label>
                <label>About the company (optional)<textarea name="description" rows="3" maxlength="3000">{{ old('description', $company->description) }}</textarea></label>
                <div class="em-pair">
                    <label>Phone (optional)<input type="tel" name="phone" maxlength="30" value="{{ old('phone', $company->phone) }}"></label>
                    <label>Address (optional)<input name="address" maxlength="255" value="{{ old('address', $company->address) }}"></label>
                </div>
                <x-employer.zip :model="$company"/>
            </section>
            <button type="submit" class="em-btn primary">{{ $company->status->value === 'rejected' ? 'Resubmit company for review' : ($posting ? 'Save and continue to job' : 'Save company') }}</button>
        </form>
    </div>
</x-employer.layout>
