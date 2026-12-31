@if ($card || $entry)
    @php
        if ($card) {
            $steps = collect(\App\Enums\HiringStage::cases())
                ->reject(fn ($stage) => $stage === ($card->stage === \App\Enums\HiringStage::Rejected
                    ? \App\Enums\HiringStage::Hired : \App\Enums\HiringStage::Rejected))
                ->mapWithKeys(fn ($stage) => [$stage->label() => $visitedStages->containsStrict($stage)]);
            $current = $card->stage->label();
        } else {
            $steps = collect([
                'Applied' => true,
                'Reviewed' => (bool) $entry->reviewed_at,
                'Invited' => (bool) $entry->invited_at,
                'Interviewed' => $meetings->contains('attendance', 'completed'),
                'Offer sent' => $offers->isNotEmpty(),
                $entry->rejected_at ? 'Not selected' : 'Hired' => (bool) ($entry->rejected_at || $entry->hired_at),
            ]);
            $current = $steps->filter()->keys()->last();
        }
    @endphp
    <ol class="record-progress" aria-label="{{ $card ? 'Pipeline stages' : 'Application milestones' }}">
        @foreach ($steps as $label => $reached)
            <li @class(['reached' => $reached]) @if ($label === $current) aria-current="step" @endif>
                @if ($label === $current)
                    <flux:icon.arrow-right-circle class="size-4"/>
                @elseif ($reached)
                    <flux:icon.check-circle class="size-4"/><span class="sr-only">Previously reached</span>
                @else
                    <span class="step-dot"></span><span class="sr-only">No recorded activity</span>
                @endif
                {{ $label }}
            </li>
        @endforeach
    </ol>
@endif
