<label class="mt-3 block" x-data="{ tag: @js($existing ? old('photo_sites.'.$existing['id'], $existing['site'] ?? '') : '') }"
    x-effect="if (tag && tag !== 'main' && !sites.some(site => site.id === tag)) tag = ''">
    Photo location
    <select x-model="tag" @if ($existing) name="photo_sites[{{ $existing['id'] }}]" @else :name="'uploads['+index+'][site]'" @endif>
        <option value="">Company gallery only</option>
        <option value="main">Main workplace</option>
        <template x-for="(location, position) in sites" :key="location.key">
            <option :value="location.id" :selected="tag === location.id" x-text="(position + 1) + ' · ' + (location.name || 'Unnamed location')"></option>
        </template>
    </select>
</label>
