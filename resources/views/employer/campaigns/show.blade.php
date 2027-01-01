@php
    use App\Models\JobCampaign;
@endphp
<x-employer.layout title="Sharing kit">
    <a class="em-link" href="{{ route('employer.campaigns.index') }}">← Job marketing</a>
    <div class="em-heading mt-4">
        <div class="min-w-0 wrap-anywhere">
            <h1>{{ $campaign->name }}</h1>
            <p>{{ $job->title }} · {{ $job->employer->name }}</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.listings.show', $job) }}">Listing preview</a>
            @if ($available && auth()->user()->can('jobs.own.update'))
                <form method="post" action="{{ route('employer.campaigns.status', $campaign) }}"
                    data-confirm="{{ $art ? 'Pause all links and QR codes for this campaign? Visitors will see the job board until you resume.' : 'Reactivate all links and QR codes for this campaign?' }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="active" value="{{ $art ? 0 : 1 }}">
                    <button class="em-btn {{ $art ? 'danger' : 'primary' }}">{{ $art ? 'Pause campaign' : 'Resume campaign' }}</button>
                </form>
            @endif
        </div>
    </div>
    @if ($art)
        @include('employer.sharing-kit')
    @else
        <div class="em-card em-fields">
            <h2>{{ $available ? 'Campaign paused' : 'Opening unavailable' }}</h2>
            <p>Links and QR codes now lead to the job board. {{ $available ? 'Resume to use the existing materials again.' : 'Create a new kit if you publish this job again.' }}</p>
        </div>
    @endif

    <section class="em-card em-fields">
        <div class="em-row justify-between">
            <h2>Campaign results</h2>
            @can('applications.own.view')
                <a class="em-link" href="{{ route('employer.analytics.distribution', ['listing' => $job->id]) }}">Compare sources and hires →</a>
            @endcan
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-sm whitespace-nowrap">
                <thead><tr><th class="py-3 text-left">Source</th>
                    @foreach (JobCampaign::METRICS as $label)<th class="pl-5">{{ $label }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach (JobCampaign::CHANNELS as $key => $label)
                        <tr class="border-t border-[var(--line)]">
                            <th class="py-2 text-left font-medium">{{ $label }}</th>
                            @foreach (JobCampaign::METRICS as $event => $text)<td class="pl-5">{{ number_format($metrics[$key][$event] ?? 0) }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-[var(--line)] font-bold">
                    <th class="py-3 text-left">Total</th>
                    @foreach (JobCampaign::METRICS as $event => $text)<td>{{ number_format(array_sum(array_column($metrics, $event))) }}</td>@endforeach
                </tr></tfoot>
            </table>
        </div>
        <p class="text-sm">Views count the first job open per browser session each UTC day across all sources. QR views count visits after scanning. Quick Apply starts and submissions can be attributed for seven days. External applications are measured by outbound clicks.</p>
    </section>
</x-employer.layout>
