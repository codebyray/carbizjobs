<x-employer.layout title="Job workspace">
    <div class="pipeline workspace" data-workspace data-token="{{ csrf_token() }}">
        <div class="em-heading">
            <div>
                <h1>Job search workspace</h1>
                <p>Your stages, notes and priorities are private. Moving a card never contacts an employer.</p>
            </div>
            <div class="em-row">
                <a class="em-btn" href="{{ route('candidate.insights.index') }}"><flux:icon.chart-bar class="size-4"/> Insights</a>
                <a class="em-btn" href="{{ route('offers.compare') }}"><flux:icon.scale class="size-4"/> Compare offers</a>
                <a class="em-btn" href="{{ route('jobs.index') }}"><flux:icon.magnifying-glass class="size-4"/> Find jobs</a>
                @can('applications.own.create')
                    <button type="button" class="em-btn primary" data-editor="{{ route('candidate.applications.add') }}" aria-haspopup="dialog">
                        <flux:icon.plus class="size-4"/> Add outside job
                    </button>
                @endcan
            </div>
        </div>
        <form class="pipeline-filters em-card em-fields" action="{{ route('candidate.applications.board') }}" role="search">
            @if ($closed)<input type="hidden" name="view" value="closed">@endif
            @if (!empty($filters['due']))<input type="hidden" name="due" value="1">@endif
            <label>Search jobs
                <input type="search" name="q" maxlength="100" placeholder="Job title, company or label" value="{{ $filters['q'] ?? '' }}">
            </label>
            <label>Source
                <select name="source">
                    <option value="">All sources</option>
                    @foreach (\App\Services\ApplicationWorkspace::SOURCES as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['source'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Priority
                <select name="priority">
                    <option value="">All priorities</option>
                    @foreach (\App\Models\JobApplication::PRIORITIES as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['priority'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
            <a class="em-link" href="{{ route('candidate.applications.board') }}">Reset</a>
        </form>
        <div data-results>
            @include('candidate.workspace.board')
        </div>
        <dialog class="account-dialog pipeline-dialog" aria-labelledby="workspace-editor-title"></dialog>
    </div>
</x-employer.layout>
