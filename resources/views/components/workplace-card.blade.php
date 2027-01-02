@props(['site', 'expanded' => false])
<details class="facility-card" @if ($expanded) open @endif
    @isset($site['anchor'])
        id="{{ $site['anchor'] }}" x-data
        x-init="if (location.hash === '#' + $el.id) $el.open = true"
        @hashchange.window="if (location.hash === '#' + $el.id) $el.open = true"
    @endisset>
    <summary>
        <flux:icon.building-storefront class="size-5"/>
        <span>{{ $site['title'] }}@if ($site['place'])<small>{{ $site['place'] }}</small>@endif</span>
        <flux:icon.chevron-down class="size-4"/>
    </summary>
    @if ($site['photos'])
        <div class="facility-thumbnails" x-data>
            @foreach ($site['photos'] as $index => $photo)
                <button type="button" aria-label="Enlarge photo · {{ $photo['caption'] }}" @click="document.getElementById('company-photo-{{ $index }}').showModal()">
                    <img src="{{ $photo['url'] }}" alt="{{ $photo['caption'] }}" loading="lazy">
                </button>
            @endforeach
        </div>
    @endif
    <dl>
        @foreach ($site['facts'] as $label => $value)
            <div>
                <dt>{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
</details>
