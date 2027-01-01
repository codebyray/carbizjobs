<section class="em-card talent-saved" x-data>
    <div class="em-row justify-between">
        <h2>Saved searches <span class="shortlist-count">{{ $searches->count() }}</span></h2>
        <button type="button" class="em-btn compact" @click="$refs.saveSearch.showModal()"><flux:icon.bookmark class="size-4"/> Save current search</button>
    </div>
    @if ($searches->isNotEmpty())
        <div class="em-row mt-3">
            @foreach ($searches as $saved)
                <div class="talent-saved-item" x-data>
                    <a class="em-link" href="{{ route('employer.search.index', ['company' => $company->id] + $saved->filters) }}">{{ $saved->name }}</a>
                    <button type="button" class="em-btn compact ml-2" aria-label="Manage alerts for {{ $saved->name }}" @click="$refs.alertSettings.showModal()">
                        <flux:icon.bell class="size-4"/> {{ $saved->frequency === 'off' ? 'Alerts off' : \App\Models\CandidateSearch::FREQUENCIES[$saved->frequency] }}
                    </button>
                    <dialog class="account-dialog" x-ref="alertSettings" aria-labelledby="alerts-title-{{ $saved->id }}">
                        <form method="post" action="{{ route('employer.search.frequency', $saved) }}">
                            @csrf
                            @method('PATCH')
                            <header>
                                <h2 id="alerts-title-{{ $saved->id }}">{{ $saved->name }}</h2>
                                <button type="button" aria-label="Close" @click="$refs.alertSettings.close()"><flux:icon.x-mark class="size-5"/></button>
                            </header>
                            <div class="dialog-content em-fields">
                                @include('employer.search.frequency', ['current' => $saved->frequency])
                            </div>
                            <footer>
                                <button type="button" class="em-btn" @click="$refs.alertSettings.close()">Cancel</button>
                                <button class="em-btn primary">Save alerts</button>
                            </footer>
                        </form>
                    </dialog>
                    <form method="post" action="{{ route('employer.search.destroy', $saved) }}" data-confirm="Remove “{{ $saved->name }}” from your saved searches?">
                        @csrf
                        @method('DELETE')
                        <button class="p-2" aria-label="Remove saved search {{ $saved->name }}"><flux:icon.x-mark class="size-4"/></button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
    <dialog class="account-dialog" x-ref="saveSearch" aria-labelledby="save-search-title">
        <form method="post" action="{{ route('employer.search.store') }}">
            @csrf
            @foreach ($query as $field => $value)
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endforeach
            <header>
                <h2 id="save-search-title">Save current search</h2>
                <button type="button" aria-label="Close" @click="$refs.saveSearch.close()"><flux:icon.x-mark class="size-5"/></button>
            </header>
            <div class="dialog-content em-fields">
                <p>Save the filters applied to these results for {{ $company->name }}. Each time you open this search, it checks current profiles.</p>
                <label>Search name<input name="name" type="text" maxlength="60" required autofocus placeholder="Denver technicians"></label>
                @include('employer.search.frequency', ['current' => 'off'])
            </div>
            <footer>
                <button type="button" class="em-btn" @click="$refs.saveSearch.close()">Cancel</button>
                <button class="em-btn primary">Save search</button>
            </footer>
        </form>
    </dialog>
</section>
