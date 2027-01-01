<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Open positions{{ $company ? ' at '.$company->name : '' }}</title>
    <style>
        :root { --accent: #{{ $accent }}; --ink: #10233e; --line: #dbe5f1; --blue: #075faa }
        * { box-sizing: border-box }
        body { margin: 0; font: 15px/1.45 system-ui, sans-serif; color: var(--ink); background: white; overflow-wrap: anywhere }
        main { border: 1px solid var(--line); border-top: 5px solid var(--accent); border-radius: 14px; padding: clamp(14px, 3vw, 26px) }
        header, footer, nav, .job { display: flex; align-items: center; gap: 14px }
        header { margin-bottom: 18px }
        header img, .initial { width: 48px; height: 48px; border: 1px solid var(--line); border-radius: 12px; flex: none; object-fit: contain }
        .initial { display: grid; place-items: center; color: var(--blue); background: #eef6ff; font-size: 22px; font-weight: 750 }
        h1, h2, p { margin: 0 }
        h1 { font-size: clamp(19px, 4vw, 24px); line-height: 1.2; letter-spacing: -.03em }
        h2 { font-size: 16px; line-height: 1.35; color: var(--ink) }
        a { color: var(--blue); font-weight: 650; text-decoration: none }
        a:focus-visible { outline: 3px solid var(--blue); outline-offset: 2px }
        a:hover, .job:hover h2 { text-decoration: underline }
        .jobs { display: grid; gap: 10px }
        .cards { grid-template-columns: repeat(auto-fit,minmax(min(100%,260px),1fr)) }
        .job { justify-content: space-between; padding: 16px; border: 1px solid var(--line); border-radius: 12px }
        .job:hover { text-decoration: none; border-color: var(--accent); background: #f7faff }
        .job span { color: #475f7a; font-size: 14px; display: block; margin-top: 5px; font-weight: 450 }
        .job strong { display: inline-block; color: #096447; background: #e7f7ef; font-size: 13px; padding: 3px 8px; border-radius: 6px; margin-top: 9px }
        .job b { font-size: 20px; color: var(--accent) }
        p, footer, nav { color: #475f7a; font-size: 14px }
        nav, footer { flex-wrap: wrap; margin-top: 18px; justify-content: space-between }
        footer { font-size: 13px; padding-top: 14px; border-top: 1px solid var(--line) }
        .empty { padding: 20px; background: #f4f8fc; border-radius: 10px }
        .environment-banner { font-size: 12px; text-align: center; background: #dff2ff; padding: 4px }
    </style>
</head>
<body>
    <x-environment-banner/>
    <main>
        @if ($company)
            <header>
                @if ($logo = $company->logoUrl())
                    <img src="{{ $logo }}" alt="">
                @else
                    <span class="initial" aria-hidden="true">{{ Str::upper(Str::substr($company->name, 0, 1)) }}</span>
                @endif
                <div>
                    <h1>{{ $company->name }}</h1>
                    <p>{{ $jobs->total() }} open {{ Str::plural('position', $jobs->total()) }}</p>
                </div>
            </header>
            <div @class(['jobs', 'cards' => $cards])>
                @forelse ($jobs as $job)
                    <a class="job" href="{{ $job->publicUrl($preview ? null : 'widget') }}" target="_blank" rel="noopener noreferrer">
                        <div>
                            <h2>{{ $job->title }}</h2>
                            <span>{{ $job->workplace === App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }} · {{ $job->employmentType->name }}{{ $job->workplace === App\Enums\Workplace::Hybrid ? ' · Hybrid' : '' }}</span>
                            @if ($pay = $job->payLabel())<strong>{{ $pay }}</strong>@endif
                        </div>
                        <b aria-hidden="true">↗</b>
                    </a>
                @empty
                    <p class="empty">No matching openings right now. Check back soon or follow us on our career page.</p>
                @endforelse
            </div>
            @if ($jobs->hasPages() || $jobs->currentPage() > 1)
                <nav aria-label="Job pages">
                    @if ($jobs->currentPage() > $jobs->lastPage())
                        <a href="{{ $jobs->url(1) }}">Back to first page</a>
                    @else
                        @if ($jobs->previousPageUrl())<a href="{{ $jobs->previousPageUrl() }}">← Previous</a>@endif
                        <span>Page {{ $jobs->currentPage() }} of {{ $jobs->lastPage() }}</span>
                        @if ($jobs->nextPageUrl())<a href="{{ $jobs->nextPageUrl() }}">Next →</a>@endif
                    @endif
                </nav>
            @endif
        @else
            <h1>Open positions</h1>
            <p class="empty">No positions available right now. Please check back later.</p>
        @endif
        <footer>
            @if ($company)<a href="{{ $company->publicUrl() }}{{ $preview ? '' : '?via=widget' }}" target="_blank" rel="noopener noreferrer">View career page ↗</a>@endif
            <span>Powered by <a href="{{ route('home') }}" target="_blank" rel="noopener noreferrer">Car Business Jobs</a></span>
        </footer>
    </main>
</body>
</html>
