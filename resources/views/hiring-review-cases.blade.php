@php
    use App\Models\HiringReviewCase;
    $title = $staff ? 'Hiring ratings cases' : 'My hiring ratings cases';
    $labels = ['filed' => 'Statement', 'appeal' => 'Appeal'] + HiringReviewCase::OUTCOMES;
@endphp
<x-employer.layout :title="$title">
    <a class="em-link" href="{{ route($staff ? 'admin.companies.reputations.index' : 'disputes.index') }}">← {{ $staff ? 'Hiring ratings' : 'My disputes & appeals' }}</a>
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ $staff ? 'Review threats and privacy risks first. Keep the reporter’s statement confidential.' : 'Track reports and disputes privately. You can appeal a decision once for review by a different staff member.' }}</p>
        </div>
        @if ($staff && isset($filters['company']))
            <a class="em-btn" href="{{ route('admin.disputes.ratings.index') }}">All companies</a>
        @elseif (isset($company))
            <x-hiring-concern :company-id="$company->id" :name="$company->name" :owner="$company->user_id === auth()->id()" :open="true"/>
        @endif
    </div>
    @if ($staff)
        <nav class="em-tabs" aria-label="Case status">
            @foreach (['open' => 'Awaiting review', 'resolved' => 'Resolved'] as $key => $label)
                <a href="{{ route('admin.disputes.ratings.index', ['status' => $key] + $filters) }}" @if ($key === $status) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif
    @forelse ($cases as $case)
        <article class="em-card em-fields">
            <div class="em-row justify-between">
                <div>
                    <div class="em-kicker">{{ $case->dispute() ? 'Dispute' : 'Report' }} #{{ $case->id }} · {{ $case->business_name }}</div>
                    <h2>{{ $case->label() }}</h2>
                </div>
                <span class="em-badge {{ $case->status === 'open' ? 'pending' : 'active' }}">
                    {{ $case->status === 'open' ? ($case->appealed ? 'Appeal pending' : 'Awaiting review') : 'Resolved' }}
                </span>
            </div>
            @foreach ($case->history as $entry)
                <div class="rounded-xl bg-[var(--soft)] p-4">
                    <strong>{{ $labels[$entry['event']] }} · {{ $entry['date'] }}</strong>
                    <p class="whitespace-pre-line mt-2">{{ $entry['text'] }}</p>
                </div>
            @endforeach
            @if ($staff)
                @php($profile = $profiles->get($case->employer_id))
                @if (isset($case->evidence['ratings']))
                    <details>
                        <summary class="em-link cursor-pointer">{{ $case->evidence['held'] ? 'Ratings on hold when the case was filed' : 'Public ratings when the case was filed' }}</summary>
                        <div class="mt-3"><x-employer-reputation :summary="$case->evidence['ratings'] + ['response' => $case->evidence['response']]"/></div>
                    </details>
                @endif
                @if ($case->status === 'open')
                    @php($actions = $case->outcomes($profile))
                    <p class="text-sm">Only actions matching the original content are available. Confirming a concern records the finding without changing the ratings.</p>
                    <form method="POST" class="grid gap-4" data-confirm="Case #{{ $case->id }} · {{ $case->business_name }}" action="{{ route('admin.disputes.ratings.resolve', $case->id) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="version" value="{{ $case->version }}">
                        <input type="hidden" name="profile_version" value="{{ $profile?->version }}">
                        <label>Decision
                            <select name="action" required>
                                <option value="">Choose an outcome</option>
                                @foreach ($actions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Explanation for the requester
                            <textarea name="decision" required minlength="15" maxlength="800" rows="3" placeholder="Explain the outcome without identifying anyone or disclosing other reports."></textarea>
                        </label>
                        <button class="em-btn primary">Resolve case</button>
                    </form>
                @endif
            @elseif ($case->status !== 'open' && ! $case->appealed)
                <details>
                    <summary class="em-link cursor-pointer">Appeal decision</summary>
                    <form method="POST" class="mt-4 grid gap-4" action="{{ route('disputes.ratings.appeal', $case->id) }}" data-confirm="Appeal case #{{ $case->id }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $case->version }}">
                        <label>Why should we reconsider?
                            <textarea name="details" required minlength="20" maxlength="1500" rows="4"></textarea>
                        </label>
                        <button class="em-btn primary">Submit appeal</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        <div class="em-card em-fields"><p>No hiring ratings cases here.</p></div>
    @endforelse
    {{ $cases->links() }}
</x-employer.layout>
