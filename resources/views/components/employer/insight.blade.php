@props(['insight', 'suggested' => null])
<section class="em-card quality-insight">
    <h2><flux:icon.light-bulb class="size-5"/> {{ $insight->label }}</h2>
    <p>{{ $insight->evidence }} {{ $insight->advice }}</p>
    @if ($suggested)
        <div>
            <strong>Optional upgrade · {{ $suggested->label() }} for {{ $suggested->price() }}</strong>
            <p>{{ $suggested->description() }}</p>
            <a class="em-link" href="#upgrades">Compare upgrade options →</a>
        </div>
    @endif
</section>
