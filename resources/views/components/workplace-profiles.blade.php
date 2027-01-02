@props(['profiles'])
@if ($profiles)
    <section id="facilities" class="facility-profiles">
        <h2>Automotive workplace</h2>
        <p>Details provided by the employer. Equipment, training and amenities can vary by location.</p>
        @foreach ($profiles as $site)
            <x-workplace-card :site="$site" :expanded="$loop->first"/>
        @endforeach
    </section>
@endif
