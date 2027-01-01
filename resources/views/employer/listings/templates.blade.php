<x-employer.layout title="Job templates">
    <div class="em-heading">
        <div>
            <h1>Job templates</h1>
            <p>Start with a common automotive role or reuse your own job details.</p>
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('employer.templates.questions.index') }}"><flux:icon.clipboard-document-list class="size-4"/> Question library</a>
            <a class="em-btn primary" href="{{ route('employer.templates.create') }}"><flux:icon.plus class="size-4"/> New template</a>
        </div>
    </div>

    <section class="em-card">
        <header class="portal-section-title">
            <h2><flux:icon.bookmark class="size-5"/> My templates</h2>
            <span class="text-sm font-semibold text-[var(--secondary)]">{{ $templates->total() }} saved</span>
        </header>
        @forelse ($templates as $template)
            <article class="listing-line flex-wrap justify-between" aria-label="{{ $template->name }}">
                <div class="min-w-0">
                    <h3 class="font-bold">{{ $template->name }}</h3>
                    <p class="text-sm">{{ $template->title }} · Updated {{ $template->updated_at->diffForHumans() }}</p>
                    @if ($template->summary || $template->description || $template->benefits || \App\Support\AutomotiveDetails::facts($template))
                        <details class="mt-2 max-w-prose text-sm">
                            <summary class="em-link cursor-pointer">Preview details</summary>
                            @if ($template->summary)
                                <p class="mt-3 whitespace-pre-line">{{ $template->summary }}</p>
                            @endif
                            @if ($template->description)
                                <p class="mt-3 whitespace-pre-line">{{ $template->description }}</p>
                            @endif
                            <x-board.automotive-details :job="$template"/>
                            @if ($template->benefits)
                                <p class="mt-3 whitespace-pre-line"><strong>Benefits</strong><br>{{ $template->benefits }}</p>
                            @endif
                        </details>
                    @endif
                    @if ($template->is_confidential)
                        <small>Company name and logo hidden</small>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($posting)
                        <a class="em-btn compact primary" href="{{ route('employer.listings.create', ['template' => $template->id, 'company' => $company]) }}">
                            <flux:icon.plus class="size-4"/> Use template
                        </a>
                    @endif
                    @can('jobs.own.update')
                        <a class="em-btn compact" href="{{ route('employer.templates.edit', $template) }}"><flux:icon.pencil class="size-4"/> Edit</a>
                    @endcan
                    @can('jobs.own.delete')
                        <form method="POST" action="{{ route('employer.templates.destroy', $template) }}" data-confirm="Delete “{{ $template->name }}”? Existing job listings will stay unchanged.">
                            @csrf
                            @method('DELETE')
                            <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete</button>
                        </form>
                    @endcan
                </div>
            </article>
        @empty
            <p class="p-5">
                Your private library is empty.
                @if ($starters->isNotEmpty()) Customize a starter below or create your own template. @endif
                @if ($posting && auth()->user()->can(['jobs.own.view', 'jobs.own.update']))
                    You can also choose <strong>Save as template</strong> on a listing preview.
                @endif
            </p>
        @endforelse
        @if ($templates->hasPages())
            <div class="p-5">{{ $templates->appends(['company' => $company])->links() }}</div>
        @endif
    </section>

    @if ($starters->isNotEmpty())
        <div class="em-heading">
            <div>
                <h2>Automotive starters</h2>
                <p>Review the suggested duties and qualifications. Only add benefits you offer.</p>
            </div>
        </div>
        <div class="grid items-start gap-4 lg:grid-cols-2">
            @foreach ($starters as $slug => $starter)
                <article class="em-card mb-0! grid gap-3 p-5" id="starter-{{ $slug }}" aria-label="{{ $starter->title }}">
                    <h3 class="text-lg font-bold">{{ $starter->title }}</h3>
                    <p class="lg:min-h-[2lh]">{{ $starter->summary }}</p>
                    <details>
                        <summary class="em-link cursor-pointer text-sm">Preview details</summary>
                        <p class="mt-3 text-sm whitespace-pre-line">{{ $starter->description }}</p>
                        <p class="mt-3 text-sm"><strong>Optional benefits</strong> · {{ implode(' · ', config('job-templates')[$slug]['ideas']) }}</p>
                    </details>
                    <div class="flex flex-wrap gap-2 border-t border-[var(--line)] pt-4">
                        @if ($posting)
                            <a class="em-btn compact primary" href="{{ route('employer.listings.create', ['template' => $slug, 'company' => $company]) }}">
                                <flux:icon.plus class="size-4"/> Use template
                            </a>
                        @endif
                        <a class="em-btn compact" href="{{ route('employer.templates.create', ['starter' => $slug]) }}">
                            <flux:icon.pencil class="size-4"/> Customize
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</x-employer.layout>
