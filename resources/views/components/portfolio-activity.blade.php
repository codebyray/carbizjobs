@props(['series', 'dates', 'days', 'sources', 'applications'])
@include('admin.analytics-trends', ['section' => 'portfolio', 'icon' => 'chart-bar', 'heading' => 'Daily engagement'])
<p class="platform-context my-4">
    A view counts when a project stays in view for a second or someone enlarges a photo.
    We count each project once a day per account or guest session. Photo enlargements count once per view.
    Employer views include approved employers and authorized recruiting readers.
</p>
<section class="portal-section mb-5">
    <header class="portal-section-title">
        <h2><flux:icon.chart-pie class="size-5"/> Where views started</h2>
    </header>
    <div class="grid gap-5 p-5 sm:grid-cols-3">
        @foreach (['profile' => 'Professional profiles', 'record' => 'Recruiting records', 'application' => 'Quick Apply samples'] as $key => $label)
            <div class="min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span>{{ $label }}</span>
                    <strong>{{ number_format($sources[$key]) }}</strong>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" aria-hidden="true">
                    <div class="h-full rounded-full bg-blue-600 dark:bg-sky-400" style="width: {{ 100 * $sources[$key] / max(1, $series['views']['total']) }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="platform-context px-5 pb-5">
        Recruiting views combine records and Quick Apply samples. Each view goes to the first place it was counted.
        @if ($applications !== null)
            <strong>{{ number_format($applications) }} {{ Str::plural('application', $applications) }}</strong> submitted during this period still {{ $applications === 1 ? 'has' : 'have' }} linked work samples.
        @endif
    </p>
</section>
