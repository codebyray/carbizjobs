@php
    use App\Enums\HiringStage;
    $view = $board ? 'board' : 'list';
@endphp
<x-employer.layout title="Recruiting pipeline">
    <div class="pipeline" data-pipeline @if ($openEntry) data-open-entry="{{ route('employer.pipeline.show',$openEntry) }}" @endif data-added="{{ session('added_entry') }}">
        <div class="em-heading">
            <div>
                <h1>Recruiting pipeline</h1>
                <p>Manage stages and follow-ups. Only you can see your private notes.</p>
            </div>
            <div class="em-row">
                @can('applications.own.update')
                    <a class="em-btn" href="{{ route('employer.finalists.index', Arr::only($filters, ['listing'])) }}"><flux:icon.star class="size-4"/> Finalists</a>
                @endcan
                <a class="em-btn" href="{{ route('employer.teams.index') }}"><flux:icon.user-group class="size-4"/> Hiring teams</a>
                <a class="em-btn" href="{{ route('employer.analytics.recruiting', Arr::only($filters,['company','listing'])) }}"><flux:icon.chart-bar class="size-4"/> Recruiting analytics</a>
                @if ($canEdit)
                    <button class="em-btn primary" type="button" data-open-add aria-haspopup="dialog"><flux:icon.plus class="size-4"/> Add candidate</button>
                @endif
            </div>
        </div>
        @include('employer.comparison.picker')
        <form class="pipeline-filters em-card em-fields" action="{{ route('employer.pipeline.index') }}" method="GET" role="search">
            <input type="hidden" name="view" value="{{ $view }}">
            @if (isset($filters['follow']))
                <input type="hidden" name="follow" value="{{ $filters['follow'] }}">
            @endif
            @if (!empty($filters['mine']))
                <input type="hidden" name="mine" value="1">
            @endif
            <label>Candidate
                <input type="search" name="q" placeholder="Name, skill or city" maxlength="100" value="{{ $filters['q'] ?? '' }}">
            </label>
            <label>Company
                <select name="company">
                    <option value="">All companies</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected($company->id == ($filters['company'] ?? null))>{{ $company->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Position
                <select name="listing">
                    <option value="">All positions</option>
                    @foreach ($jobs as $job)
                        <option data-company="{{ $job->employer_id }}" value="{{ $job->id }}" @selected($job->id == ($filters['listing'] ?? null))>{{ $job->title }} · {{ $job->city ?: 'Remote' }} · #{{ $job->id }}</option>
                    @endforeach
                </select>
            </label>
            <label>Stage
                <select name="stage">
                    <option value="">All stages</option>
                    @foreach (HiringStage::cases() as $stage)
                        <option value="{{ $stage->value }}" @selected(($filters['stage'] ?? '') === $stage->value)>{{ $stage->label() }}</option>
                    @endforeach
                </select>
            </label>
            <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
            <a class="em-link" href="{{ route('employer.pipeline.index', ['view' => $view]) }}">Reset</a>
        </form>
        <div data-pipeline-results>
            @include('employer.pipeline.results')
        </div>
        @if ($canEdit)
            @include('employer.pipeline.add')
        @endif
        <dialog id="pipeline-detail" class="account-dialog pipeline-dialog" aria-labelledby="pipeline-title"></dialog>
        <template id="board-toast"><x-portal-toast><span data-toast-text></span></x-portal-toast></template>
        <template id="board-error-toast"><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
    </div>
</x-employer.layout>
