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
        <div data-job-kit class="grid min-w-0 items-start gap-x-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
            <script type="application/json" data-kit-data>{!! Illuminate\Support\Js::encode($art) !!}</script>
            <div class="min-w-0">
                <section class="em-card em-fields">
                    <h2>Share the opening</h2>
                    @if ($art['test'])
                        <p class="em-kicker">Test environment · Use these links and graphics for testing only</p>
                    @endif
                    <label>Where will you share it?
                        <select name="channel">
                            @foreach (array_slice(JobCampaign::CHANNELS, 0, 6) as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Tracked link
                        <input data-kit-link readonly value="{{ $campaign->url('link') }}">
                    </label>
                    <label>Suggested post
                        <textarea data-kit-post rows="4" readonly></textarea>
                    </label>
                    <div class="em-row">
                        <button class="em-btn primary" data-copy-field="link"><flux:icon.link class="size-4"/> Copy link</button>
                        <button class="em-btn" data-copy-field="post"><flux:icon.clipboard-document class="size-4"/> Copy post</button>
                        <button class="em-btn" data-kit-share hidden><flux:icon.share class="size-4"/> Share</button>
                    </div>
                    <div class="em-row text-sm">
                        <span>Open in</span>
                        <a class="em-link" target="_blank" rel="noopener noreferrer" href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($campaign->url('linkedin')) }}">LinkedIn ↗</a>
                        <a class="em-link" target="_blank" rel="noopener noreferrer" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($campaign->url('facebook')) }}">Facebook ↗</a>
                        <a class="em-link" href="mailto:?subject={{ rawurlencode($job->title.' at '.$job->employer->name) }}&amp;body={{ rawurlencode($campaign->url('email')) }}">Email ↗</a>
                    </div>
                    <small>Each shortcut uses its own tracking link. Employee referrals measure job traffic only and do not award membership credits.</small>
                </section>
                <section class="em-card em-fields">
                    <div class="flex flex-wrap items-center gap-4">
                        <img class="size-28 rounded-lg" src="{{ $art['codes']['qr'] }}" alt="QR code for {{ $job->title }}">
                        <div class="min-w-0 flex-1 basis-44">
                            <h2>Standalone QR code</h2>
                            <p class="mt-1 mb-3 text-sm">For signage, business cards and events.</p>
                            <a class="em-btn compact primary" href="{{ $art['codes']['qr'] }}" download="job-{{ $job->id }}-qr.png"><flux:icon.arrow-down-tray class="size-4"/> Download QR</a>
                        </div>
                    </div>
                </section>
            </div>
            <section class="em-card em-fields min-w-0">
                <h2>Graphics &amp; hiring flyer</h2>
                <div class="em-pair">
                    <label>Format
                        <select name="format">
                            <option value="square">Square · 1080 × 1080</option>
                            <option value="wide">Landscape · 1200 × 630</option>
                            <option value="flyer">Flyer · US Letter</option>
                        </select>
                    </label>
                    <label>Design
                        <select name="theme"><option value="midnight">Midnight blue</option><option value="light">Light</option></select>
                    </label>
                </div>
                <canvas class="mx-auto block h-auto w-full max-w-[485px] rounded-lg border border-[var(--line)]" aria-label="Preview for {{ $job->title }}" role="img"></canvas>
                <p class="text-sm" data-kit-status role="status">Preparing your preview…</p>
                <div class="em-row">
                    <button class="em-btn primary" data-kit-download disabled><flux:icon.arrow-down-tray class="size-4"/> Download PNG</button>
                    <button class="em-btn" data-kit-print disabled><flux:icon.printer class="size-4"/> Print flyer / Save PDF</button>
                </div>
            </section>
        </div>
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
