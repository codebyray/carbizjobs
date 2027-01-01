<x-employer.layout title="Checklist templates">
    <a class="em-link" href="{{ route('hires.index') }}">← New hire workspace</a>
    <div class="em-heading">
        <div>
            <h1>Checklist templates</h1>
            <p>Prepare reusable onboarding tasks for a company or a specific department.</p>
        </div>
        @if ($company)
            <a class="em-btn primary" href="{{ route('hires.templates.create', $company) }}"><flux:icon.plus class="size-4"/> New template</a>
        @endif
    </div>
    @if (!$company)
        <section class="em-card em-empty">
            <h2>Approved company required</h2>
            <p>Checklist templates are available to owners of approved companies.</p>
        </section>
    @else
        @if ($companies->count() > 1)
            <form class="em-fields em-card" method="get" action="{{ route('hires.templates.index') }}">
                <div class="em-row items-end">
                    <label class="grow">Company
                        <select name="company">
                            @foreach ($companies as $option)
                                <option value="{{ $option->id }}" @selected($company->is($option))>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="em-btn self-end">Show templates</button>
                </div>
            </form>
        @endif
        <section class="em-card">
            <header class="portal-section-title">
                <h2><flux:icon.building-office class="size-5"/> {{ $company->name }}</h2>
                <strong>{{ $templates->total() }}</strong>
            </header>
            @forelse ($templates as $template)
                <article class="listing-line flex-wrap justify-between">
                    <div class="em-main">
                        <strong>{{ $template->name }}</strong>
                        <p>{{ $template->department?->name ?? 'All departments' }} · {{ count($template->items) }} {{ Str::plural('task', count($template->items)) }}</p>
                        <details class="mt-2 text-sm">
                            <summary class="em-link cursor-pointer">Preview tasks</summary>
                            <ol class="mt-2 grid gap-2">
                                @foreach ($template->items as $item)
                                    <li>{{ $item['title'] }}<p>{{ ucfirst($item['assignee']) }} · {{ \App\Models\HireTask::timing($item['day_offset']) }}</p></li>
                                @endforeach
                            </ol>
                        </details>
                    </div>
                    <div class="em-row">
                        <a class="em-btn compact" href="{{ route('hires.templates.edit', [$company, $template]) }}"><flux:icon.pencil-square class="size-4"/> Edit</a>
                        <form method="post" action="{{ route('hires.templates.update', [$company, $template]) }}" data-confirm="Delete {{ $template->name }}? Tasks already added to workspaces will stay in place.">
                            @csrf @method('DELETE')
                            <input type="hidden" name="revision" value="{{ $template->revision }}">
                            <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete</button>
                        </form>
                    </div>
                </article>
            @empty
                <div class="em-empty">
                    <h2>No templates saved yet</h2>
                    <p>Choose a starter below or create a new template. Apply it from a confirmed hire’s checklist.</p>
                </div>
            @endforelse
        </section>
        {{ $templates->links() }}
        <h2 class="mt-6 mb-3">Automotive starters</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($starters as $slug => $starter)
                <section class="em-card em-fields">
                    <strong>{{ $starter['name'] }}</strong>
                    <p class="text-sm">{{ $starter['items'][0]['title'] }} and {{ count($starter['items']) - 1 }} more tasks</p>
                    <a class="em-btn compact self-end" href="{{ route('hires.templates.create', ['company' => $company, 'starter' => $slug]) }}" aria-label="Customize {{ $starter['name'] }}">
                        <flux:icon.document-duplicate class="size-4"/> Customize
                    </a>
                </section>
            @endforeach
        </div>
    @endif
</x-employer.layout>
