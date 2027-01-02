@php
    $workplaceForm = fn ($data) => array_replace(['features' => []], is_array($data) ? $data : []);
    $locations = collect(old('locations', old('locations_ready') ? [] : $company->career_locations))
        ->filter(fn ($row) => is_array($row))->take(20)->values()
        ->map(fn ($row, $key) => [
            'key' => $key, 'id' => $row['id'] ?? Str::random(24), 'name' => $row['name'] ?? '', 'zip' => $row['zip'] ?? '',
            'workplace' => $workplaceForm($row['workplace'] ?? null),
            'invalid' => $errors->has("locations.$key.workplace.*"),
        ]);
    $photos = $company->career_photos ?? [];
@endphp
<x-employer.layout title="Career page">
    <div class="em-editor">
        <a class="em-link" href="{{ route('employer.companies.index') }}">← Companies</a>
        <div class="em-heading">
            <div><h1>Career page</h1><p>{{ $company->name }}</p></div>
            <div class="em-row">
                <a class="em-btn" href="{{ route('employer.companies.faqs.index', $company) }}"><flux:icon.question-mark-circle class="size-4"/> Manage FAQs</a>
                @if ($company->status->value === 'active')
                    @can('jobs.own.view')
                        <a class="em-btn" href="{{ route('employer.events.create', [$company, 'visit' => 1]) }}"><flux:icon.map-pin class="size-4"/> Schedule a visit</a>
                        @can('applications.own.view')
                            <a class="em-btn" href="{{ route('employer.analytics.distribution', ['company' => $company->id]) }}"><flux:icon.chart-bar class="size-4"/> Distribution analytics</a>
                        @endcan
                    @endcan
                    <a class="em-btn primary" href="{{ route('employer.companies.widget', $company) }}"><flux:icon.code-bracket class="size-4"/> Embed jobs</a>
                @endif
                <a class="em-btn" href="{{ route('employer.companies.preview', $company) }}" target="_blank" rel="noopener"><flux:icon.eye class="size-4"/> Preview saved page</a>
            </div>
        </div>
        <form method="POST" action="{{ route('employer.companies.careers.update', $company) }}" enctype="multipart/form-data"
            x-data="{ sites: @js($locations), nextKey: 20, sitePrefix: @js(Str::random(24)) }">
            @csrf @method('PUT')
            <input type="hidden" name="version" value="{{ $version }}">
            <section class="em-card em-fields">
                <div class="em-row">
                    <h2>Page visibility</h2>
                    <span class="em-badge {{ $live ? 'active' : 'pending' }}">{{ $live ? 'Public' : 'Private' }}</span>
                </div>
                @if ($live)
                    <a class="em-link wrap-anywhere" href="{{ $company->publicUrl() }}" target="_blank" rel="noopener">{{ $company->publicUrl() }} ↗</a>
                @else
                    <p class="wrap-anywhere">{{ $company->publicUrl() }}</p>
                @endif
                <div>
                    <input type="hidden" name="keep_careers_live" value="0">
                    <label class="em-check"><input type="checkbox" name="keep_careers_live" value="1" @checked(old('keep_careers_live', $company->keep_careers_live))> Keep this page public between openings</label>
                    <small>After approval, candidates with this link can follow you for future jobs. Leave unchecked to show your page only while you have a public opening.</small>
                </div>
                <div>
                    <input type="hidden" name="accept_general_applications" value="0">
                    <label class="em-check"><input type="checkbox" name="accept_general_applications" value="1" @checked(old('accept_general_applications', $company->accept_general_applications))> Accept general applications</label>
                    <small>Let candidates apply without a specific opening and optionally join your talent community. Keep the page public between openings to continue collecting applications. Turning this off pauses new submissions.</small>
                    @can('applications.own.view')
                        <a class="em-link" href="{{ route('employer.general.index', ['company' => $company->id]) }}">View general applications →</a>
                    @endcan
                </div>
                <p>Change your logo, cover, company story, culture and benefits in your company profile.</p>
                <a class="em-link" href="{{ route('employer.companies.edit', $company) }}">Edit profile →</a>
            </section>
            <section class="em-card em-fields">
                <h2>Career growth</h2>
                <label>How can someone grow on your team?
                    <textarea name="career_growth" rows="4" maxlength="2000" placeholder="Describe apprenticeships, paid certifications or a path from service advisor to service manager.">{{ old('career_growth', $company->career_growth) }}</textarea>
                </label>
            </section>
            <section class="em-card em-fields" id="automotive-workplace">
                <div>
                    <h2>Automotive workplace</h2>
                    <p>Show candidates what it’s like to work at your main site. All fields are optional and appear on your public career page and in employer comparisons.</p>
                </div>
                @include('employer.companies.workplace-fields', ['perSite' => false, 'main' => $workplaceForm(old('workplace', $company->workplace_profile))])
                <p>Have multiple sites? Add their details separately under Work locations. Leave out street addresses and personal contact information.</p>
            </section>
            <section class="em-card em-fields">
                <div>
                    <h2>Work locations</h2>
                    <p>Add up to 20 dealerships, service centers or other sites. Candidates see the name, city and state. Keep street addresses and contact details private.</p>
                </div>
                <input type="hidden" name="locations_ready" value="0" :value="1">
                <template x-for="(site, index) in sites" :key="site.key">
                    <fieldset class="rounded-xl border border-[var(--stroke)] p-4">
                        <legend class="px-1 font-semibold" x-text="'Location ' + (index + 1)"></legend>
                        <input type="hidden" :name="'locations['+index+'][id]'" :value="site.id">
                        <div class="em-pair">
                            <label>Location name
                                <input :name="'locations['+index+'][name]'" x-model="site.name" maxlength="80" required placeholder="Downtown service center">
                            </label>
                            <label x-data="zipLookup(@js(url('/locations')), site.zip)">ZIP code
                                <input :name="'locations['+index+'][zip]'" x-model="zip" @input.debounce.250ms="lookup()" required inputmode="numeric" pattern="[0-9]{5}" maxlength="5">
                                <small aria-live="polite" x-text="place || 'Enter a US ZIP code'"></small>
                            </label>
                        </div>
                        @include('employer.companies.workplace-fields', ['perSite' => true])
                        <button class="em-btn compact mt-3" type="button" @click="sites.splice(index, 1)"><flux:icon.trash class="size-4"/> Remove location</button>
                    </fieldset>
                </template>
                <div><button type="button" class="em-btn compact" :disabled="sites.length >= 20" @click="sites.push({id: sitePrefix + nextKey, key: nextKey++, name: '', zip: '', workplace: {features: []}})"><flux:icon.plus class="size-4"/> Add location</button></div>
            </section>
            <section class="em-card em-fields">
                <h2>Workplace photos and video</h2>
                @if ($media)
                    <div class="message">New photos or a new video send your company back for approval. Your career page and listings will be hidden during review.</div>
                    <label>Introduction video (optional)
                        <input type="url" name="career_video" maxlength="500" value="{{ old('career_video', $company->career_video) }}" placeholder="https://www.youtube.com/watch?v=…">
                        <small>Paste a public YouTube or Vimeo link. Clear the field to remove the video.</small>
                    </label>
                    <p>Share up to six photos across all sites. Tag a workplace or leave a photo in the general gallery. Removing a location clears its tags and keeps its photos.</p>
                    <p>Use JPG, PNG or WebP files up to 4 MB each, between 320 × 200 and 4096 × 4096 pixels. Include a description for screen readers.</p>
                @else
                    <p>Your plan doesn’t include career page media. Saved photos and video stay hidden until access is restored. You can remove them here.</p>
                    @can('subscription.own.view')
                        <a class="em-link" href="{{ route('employer.plan', ['company'=>$company->id]) }}">Compare plans →</a>
                    @endcan
                    @if ($company->career_video)
                        <label class="em-check"><input type="checkbox" name="remove_video" value="1"> Remove saved video</label>
                    @endif
                @endif
                @foreach ($photos as $photo)
                    <div class="grid min-w-0 items-center gap-4 sm:grid-cols-[140px_1fr]">
                        <img class="aspect-[3/2] w-full rounded-lg object-cover" src="{{ route('employer.companies.photo', [$company, $photo['id']]) }}" alt="{{ $photo['caption'] }}">
                        <div class="min-w-0">
                            @if ($media)
                                <label>Photo description
                                    <input name="captions[{{ $photo['id'] }}]" value="{{ old('captions.'.$photo['id'], $photo['caption']) }}" maxlength="140" required>
                                </label>
                                @include('employer.companies.photo-site', ['existing' => $photo])
                            @else
                                <p>{{ $photo['caption'] }}</p>
                            @endif
                            <label class="em-check mt-2"><input type="checkbox" name="remove[]" value="{{ $photo['id'] }}"> Remove photo {{ $loop->iteration }}</label>
                        </div>
                    </div>
                @endforeach
                @if ($media)
                    <div x-data="{ count: 0 }" class="grid min-w-0 gap-3">
                        <template x-for="index in count" :key="index">
                            <div class="em-pair">
                                <label>Workplace photo<input type="file" :name="'uploads['+index+'][image]'" accept="image/jpeg,image/png,image/webp"></label>
                                <label>Photo description<input :name="'uploads['+index+'][caption]'" maxlength="140" placeholder="Technicians training in our service bays"></label>
                                @include('employer.companies.photo-site', ['existing' => null])
                            </div>
                        </template>
                        <div class="em-row">
                            <button type="button" class="em-btn compact" @click="count++" :disabled="count >= 6"><flux:icon.photo class="size-4"/> Add photo</button>
                            <button type="button" class="em-btn compact" x-cloak x-show="count > 0" @click="count--"><flux:icon.x-mark class="size-4"/> Remove last upload</button>
                        </div>
                    </div>
                @endif
            </section>
            <div class="em-row mt-5">
                <button class="em-btn primary" type="submit"><flux:icon.check class="size-4"/> Save career page</button>
                <a class="em-link" href="{{ route('employer.companies.index') }}">Cancel</a>
            </div>
        </form>
    </div>
</x-employer.layout>
