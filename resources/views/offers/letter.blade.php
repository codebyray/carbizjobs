@php
    $terms = $letter->terms;
    $data = $terms['fields'];
@endphp
<article class="em-card offer-letter">
    <header>
        <div class="em-row">
            @if ($terms['logo'])
                <img class="em-logo" src="{{ $terms['logo'] }}" alt="">
            @else
                <span class="em-logo"><flux:icon.building-office class="size-6"/></span>
            @endif
            <div class="em-main">
                <div class="em-kicker">Private job offer</div>
                <strong>{{ $terms['company'] }}</strong>
            </div>
        </div>
        <h1>{{ $terms['title'] }}</h1>
        <div>Version {{ $letter->revision }} · {{ $letter->exists ? 'Sent '.$letter->created_at->setTimezone($data['zone'])->format('M j, Y') : 'Preview' }}</div>
    </header>
    <div class="offer-body">
        <p>Dear {{ $terms['candidate'] }},</p>
        <p>{{ $terms['intro'] }}</p>
        <dl>
            @foreach (['Compensation' => $terms['pay'], 'Start date' => \Carbon\CarbonImmutable::parse($data['start'])->format('M j, Y'), 'Location' => $data['location'], 'Schedule' => $data['schedule']] as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
        @foreach (['pay_details' => 'Additional pay details', 'benefits' => 'Benefits', 'message' => 'Additional terms and next steps'] as $key => $label)
            @if (filled($data[$key] ?? null))
                <div><h2>{{ $label }}</h2><p class="whitespace-pre-wrap">{{ $data[$key] }}</p></div>
            @endif
        @endforeach
        <p>Thank you,<br><strong>{{ $terms['signer'] }}</strong><br>{{ $terms['company'] }}</p>
    </div>
</article>
