@php
    $inviteTargets = \App\Models\JobInvitation::targets(auth()->user(), $candidates->pluck('candidate_profile_id')->all());
    use App\Models\CandidateProfile;
    use App\Models\PlatformSetting;
    $query = array_filter($filters, fn ($value) => filled($value));
    $return = $query + ['page' => $candidates->currentPage()];
    $contactOptions = \App\Support\ContactOptions::forProfiles(auth()->user(), $candidates->pluck('candidate_profile_id')->all());
    $directory = PlatformSetting::option('candidate_directory');
    $filtering = array_diff_key($query, ['list'=>true,'sort'=>true,'company'=>true]);
    $bulk = $tools->allows('bulk_actions') && $lists->isNotEmpty() && $candidates->isNotEmpty();
    $choices = collect([[null, 'All saved', $total, 'bookmark'], ['unfiled', 'Unfiled', $unfiled, 'archive-box']])
        ->concat($lists->map(fn ($list) => [(string) $list->id, $list->name, $list->entries_count, 'folder']));
    $title = $selected?->name ?? ($selection === 'unfiled' ? 'Unfiled' : 'All saved');
@endphp
<x-employer.layout title="Candidate shortlists">
    <div class="em-heading">
        <div>
            <h1>Candidate shortlists</h1>
            <p>Your saved candidates, lists and notes are private to your account.</p>
        </div>
        @if ($directory)
            <div class="em-row">
                <a class="em-btn" href="{{ route('candidates.index') }}">Browse candidates</a>
                @if ($tools->company)
                    <a class="em-btn primary" href="{{ route('employer.search.index', ['company' => $tools->company->id]) }}"><flux:icon.magnifying-glass class="size-4"/> Advanced search</a>
                @endif
            </div>
        @endif
    </div>
    <div class="shortlist-layout">
        <aside class="portal-section" x-data>
            <header class="portal-section-title"><h2><flux:icon.folder-open class="size-5"/> My lists</h2></header>
            <nav aria-label="Candidate lists" class="shortlist-nav">
                <select aria-label="Select a shortlist" @change="window.location.assign($el.value)">
                    @foreach ($choices as [$value, $label, $count])
                        <option value="{{ route('employer.shortlists.index', ['list' => $value] + $query) }}" @selected($selection === $value)>{{ $label }} ({{ $count }})</option>
                    @endforeach
                </select>
                @foreach ($choices as [$value, $label, $count, $icon])
                    <a href="{{ route('employer.shortlists.index', ['list' => $value] + $query) }}" @if ($selection === $value) aria-current="page" @endif>
                        <flux:icon :icon="$icon" class="size-4"/>{{ $label }}<span>{{ $count }}</span>
                    </a>
                @endforeach
                <button type="button" class="em-btn compact primary" @click="$refs.create.showModal()"><flux:icon.plus class="size-4"/> New list</button>
            </nav>
            @include('employer.shortlists.list-dialog', ['editing' => null])
        </aside>
        <div class="min-w-0">
            @if ($tools->company)
                <div class="em-row mb-4 justify-between">
                    @include('employer.search.company', ['action' => route('employer.shortlists.index'), 'keep' => $query])
                    @if (! $tools->allows('bulk_actions'))
                        @if (auth()->user()->can(['subscription.own.view','company.own.view']))
                            <a class="em-link text-sm" href="{{ route('employer.plan', ['company' => $tools->company->id]) }}">View plans for bulk actions →</a>
                        @endif
                    @elseif ($lists->isEmpty() && $candidates->isNotEmpty())
                        <p class="text-sm">Create a list to organize multiple candidates at once.</p>
                    @endif
                </div>
            @endif
            <section class="portal-section" x-data="{ picked: [] }">
                <header class="portal-section-title">
                    <h2>{{ $title }} <span class="shortlist-count">{{ $candidates->total() }}</span></h2>
                    @if ($selected)
                        <div class="em-row" x-data>
                            <button type="button" class="em-btn compact" @click="$refs.rename.showModal()"><flux:icon.pencil-square class="size-4"/> Rename</button>
                            @include('employer.shortlists.list-dialog', ['editing' => $selected])
                            <form method="POST" action="{{ route('employer.shortlists.delete', $selected) }}"
                                  data-confirm="Delete “{{ $selected->name }}”? All candidates and notes will stay in All saved.">
                                @csrf @method('DELETE')
                                <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete list</button>
                            </form>
                        </div>
                    @endif
                </header>
                <form method="GET" class="shortlist-search" action="{{ route('employer.shortlists.index') }}" role="search">
                    @if ($tools->company)<input type="hidden" name="company" value="{{ $tools->company->id }}">@endif
                    @if ($selection)<input type="hidden" name="list" value="{{ $selection }}">@endif
                    <label>
                        <span class="sr-only">Name, role, skill or city</span>
                        <flux:icon.magnifying-glass class="size-4"/>
                        <input type="search" name="q" maxlength="100" placeholder="Name, role, skill or city" value="{{ $filters['q'] ?? '' }}">
                    </label>
                    @foreach (['availability' => ['Any availability', CandidateProfile::AVAILABILITY], 'workplace' => ['Any workplace', CandidateProfile::WORKPLACES]] as $key => [$placeholder, $options])
                        <select name="{{ $key }}" aria-label="{{ ucfirst($key) }}">
                            <option value="">{{ $placeholder }}</option>
                            @foreach ($options as $value => $label)
                                <option value="{{ $value }}" @selected(($filters[$key] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @endforeach
                    <select name="sort" aria-label="Sort saved candidates">
                        <option value="recent">Newest saved</option>
                        <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Oldest saved</option>
                    </select>
                    <button class="em-btn primary">Search</button>
                </form>
                @if ($filtering)
                    <a class="em-link mx-5 mb-4 inline-flex text-sm" href="{{ route('employer.shortlists.index', ['list'=>$selection, 'company'=>$tools->company?->id]) }}">Clear filters</a>
                @endif
                @if ($bulk)
                    @include('employer.shortlists.bulk', ['items' => $candidates, 'source' => 'shortlist'])
                @endif
                @forelse ($candidates as $entry)
                    @include('employer.shortlists.entry', ['profile' => $entry->profile])
                @empty
                    <div class="em-empty">
                        <flux:icon.bookmark class="size-7"/>
                        @if ($filtering)
                            <h2>No matching candidates</h2>
                            <p>Try a broader search or clear your filters.</p>
                        @elseif ($selection && $total)
                            <h2>{{ $selected ? 'No candidates in this list' : 'All candidates have been filed' }}</h2>
                            <p>Use “Lists &amp; note” on a saved candidate to change their lists.</p>
                            <a class="em-link" href="{{ route('employer.shortlists.index') }}">View all saved candidates →</a>
                        @else
                            <h2>No saved candidates to show</h2>
                            <p>Save a candidate from a profile{{ $directory ? ' or the directory' : '' }} to organize them here.</p>
                        @endif
                    </div>
                @endforelse
            </section>
            {{ $candidates->links() }}
            <p class="mt-4 text-sm">Only profiles you can currently view appear here.</p>
        </div>
    </div>
    @include('contacts.composer')
</x-employer.layout>
