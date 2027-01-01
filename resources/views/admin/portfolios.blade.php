<x-employer.layout title="Portfolio analytics">
    <div class="analytics platform-analytics revenue">
        @include('admin.analytics-header', ['heading' => 'Portfolio analytics'])
        <dl class="analytics-metrics">
            @foreach ([
                ['users', 'Candidates sharing work', $shared->creators, 'Currently sharing'],
                ['photo', 'Shared projects', $shared->projects, 'Currently visible'],
                ['eye', 'Projects viewed', $viewed, 'Distinct projects this period'],
                ['paper-airplane', 'Applications with samples', $applications, 'Sent this period and still linked'],
            ] as [$icon, $label, $value, $detail])
                <div class="revenue-total">
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ number_format($value) }}</strong></dd>
                    <dd><small>{{ $detail }}</small></dd>
                </div>
            @endforeach
        </dl>
        <x-portfolio-activity :series="$series" :dates="$dates" :days="$days" :sources="$sources" :applications="null"/>
    </div>
</x-employer.layout>
