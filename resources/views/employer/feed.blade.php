@php
    $title = $admin ? 'Employer feeds' : 'Job feeds';
    $active = $feed->status === 'active';
    $pending = $feed->status === 'pending';
    $eligible = $feed->eligible();
@endphp
<x-employer.layout :title="$title">
    <a class="em-link" href="{{ route($admin ? 'admin.employer-feeds.index' : 'employer.feeds.index') }}">← {{ $title }}</a>
    <div class="em-heading">
        <div>
            <h1>{{ $feed->employer->name }}</h1>
            <p>{{ strtoupper($feed->format) }} feed · Every six hours · {{ $feed->last_success_at ? 'Last synced '.$feed->last_success_at->diffForHumans() : 'No successful imports yet' }}</p>
        </div>
        <span class="em-badge {{ $feed->status }}">{{ ucfirst($feed->status) }}</span>
    </div>
    <div class="portal-columns">
        <div class="min-w-0">
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.rss class="size-5"/> Feed settings</h2></header>
                <div class="grid gap-4 p-5 wrap-anywhere">
                    @if ($admin)
                        <div><strong>Company website</strong><p>{{ $feed->employer->website ?: 'No website provided' }}</p></div>
                    @endif
                    <div><strong>Feed URL</strong><p>{{ $feed->url }}</p></div>
                    <div><strong>Application domain</strong><p>{{ $feed->application_host }}</p></div>
                    @if ($feed->notes)<div><strong>Reviewer notes</strong><p>{{ $feed->notes }}</p></div>@endif
                    @if (! $eligible)
                        <p>An approved company and verified owner with job posting access are required to sync.</p>
                    @elseif ($pending)
                        <p>Waiting for staff approval. Sync is off until the source is approved.</p>
                    @elseif ($feed->status === 'paused')
                        <p>Sync is paused. Existing jobs keep their closing dates.</p>
                    @endif
                    @if (! $admin && in_array($feed->status, ['active', 'paused']))
                        <div class="em-row">
                            @foreach ($active ? ['sync' => 'Sync now', 'pause' => 'Pause sync'] : ['resume' => 'Resume sync'] as $action => $label)
                                @if ($eligible || $action === 'pause')
                                    <form method="POST" action="{{ route('employer.feeds.manage', $feed) }}"
                                          data-confirm="{{ $action === 'pause' ? 'Stop updates until you resume. Existing jobs keep their closing dates.' : 'Import the latest snapshot? Missing and closed positions will be taken off the board.' }}">
                                        @csrf
                                        <input type="hidden" name="revision" value="{{ $feed->revision }}">
                                        <input type="hidden" name="action" value="{{ $action }}">
                                        <button class="em-btn {{ $action === 'pause' ? 'warning' : 'primary' }}"><flux:icon :icon="$action === 'pause' ? 'pause' : 'arrow-path'" class="size-4"/> {{ $label }}</button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
                @if (! $admin && $eligible)
                    <details class="border-t border-[var(--stroke)]" @if($errors->hasAny(['application_host', 'url', 'format'])) open @endif>
                        <summary class="em-link cursor-pointer p-5">Edit feed settings</summary>
                        <x-employer.feed-form :feed="$feed"/>
                    </details>
                @endif
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.clock class="size-5"/> Import history</h2>
                    <a class="em-link" href="{{ url()->current() }}"><flux:icon.arrow-path class="size-4"/> Refresh</a>
                </header>
                @forelse ($runs as $run)
                    <div class="listing-line flex-wrap">
                        <div class="em-main">
                            <strong>{{ $run->finished_at->format('M j, Y · H:i T') }}</strong>
                            <p>{{ ucfirst($run->trigger) }} · Revision {{ $run->revision }}</p>
                            @if ($run->error)
                                <p>{{ $run->error }}</p>
                            @else
                                <p>{{ $run->added }} new · {{ $run->changed }} updated · {{ $run->closed }} closed · {{ $run->unchanged }} unchanged · {{ $run->skipped }} skipped</p>
                            @endif
                        </div>
                        <span class="em-badge {{ $run->error ? 'rejected' : 'active' }}">{{ $run->error ? 'Failed' : 'Completed' }}</span>
                    </div>
                @empty
                    <p class="p-5">Completed and failed syncs will appear here.</p>
                @endforelse
                @if ($runs->hasPages())<div class="p-5">{{ $runs->links() }}</div>@endif
            </section>
        </div>
        <div class="min-w-0">
            @if ($admin && $feed->status !== 'rejected')
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.shield-check class="size-5"/> Source review</h2></header>
                    <div class="grid gap-4 p-5">
                        @if ($pending && $eligible)
                            <p>Verify the employer controls this feed and the destination domain or has authorized its ATS provider.</p>
                            <form method="POST" action="{{ route('admin.employer-feeds.review', $feed) }}" data-confirm="Start importing from this exact source every six hours? Normal job review settings still apply.">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $feed->revision }}">
                                <input type="hidden" name="decision" value="approve">
                                <button class="em-btn primary"><flux:icon.check class="size-4"/> Approve feed</button>
                            </form>
                        @endif
                        <form class="em-fields p-0!" method="POST" action="{{ route('admin.employer-feeds.review', $feed) }}" data-confirm="Stop sync and close published and pending jobs from this feed? The owner will receive your reason.">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $feed->revision }}">
                            <input type="hidden" name="decision" value="{{ $pending ? 'reject' : 'revoke' }}">
                            <label>Reason for {{ $pending ? 'rejection' : 'revocation' }}
                                <textarea name="notes" rows="3" maxlength="1000" required placeholder="Explain what the employer needs to change.">{{ old('notes') }}</textarea>
                            </label>
                            <button class="em-btn danger">{{ $pending ? 'Reject feed' : 'Revoke approval' }}</button>
                        </form>
                    </div>
                </section>
            @endif
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.briefcase class="size-5"/> Feed jobs</h2><span class="em-badge draft">{{ $listings->total() }}</span></header>
                @forelse ($listings as $job)
                    <div class="listing-line flex-wrap">
                        <div class="em-main wrap-anywhere">
                            @if (! $admin || ($job->status->value !== 'draft' && auth()->user()->can(['employers.view','jobs.view'])))
                                <a class="em-link" href="{{ route($admin ? 'admin.listings.show' : 'employer.listings.show', $job) }}">{{ $job->title }}</a>
                            @else
                                <strong>{{ $job->title }}</strong>
                            @endif
                            <p>{{ $job->feed_job_id }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                        </div>
                        <span class="em-badge {{ $job->effectiveStatus()->value }}">{{ $job->effectiveStatus()->label() }}</span>
                    </div>
                @empty
                    <p class="p-5">Once imported, jobs and their review status appear here.</p>
                @endforelse
                @if ($listings->hasPages())<div class="p-5">{{ $listings->links() }}</div>@endif
            </section>
        </div>
    </div>
</x-employer.layout>
