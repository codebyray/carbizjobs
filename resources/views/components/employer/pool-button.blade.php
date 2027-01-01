@props(['profile' => null, 'submission' => null, 'general' => null, 'companyId' => null, 'origin' => null])
@php
    $destinations = \App\Models\TalentPool::destinations(auth()->user());
    if ($companyId) {
        $destinations = $destinations->only([$companyId]);
    }
    $person = $general?->applicant['name'] ?? $submission?->applicant['name'] ?? $profile->display_name;
@endphp
@if ($destinations->isNotEmpty())
    <div x-data="{ destination: '' }">
        <button type="button" class="em-btn compact" aria-haspopup="dialog" aria-label="Add {{ $person }} to talent pool"
                @click="$refs.picker.showModal()">
            <flux:icon.user-group class="size-4"/> Add to pool
        </button>
        <dialog class="account-dialog" x-ref="picker" aria-label="Add to talent pool" @close="$refs.poolForm.reset(); destination = ''">
            <form method="post" action="{{ route('employer.pools.add') }}" x-ref="poolForm">
                @csrf
                @if ($origin)<input type="hidden" name="origin" value="{{ $origin }}">@endif
                <input type="hidden" name="source" value="{{ $general ? 'general' : ($submission ? 'application' : 'profile') }}">
                <input type="hidden" name="id" value="{{ $general?->id ?? $submission?->id ?? $profile->id }}">
                <header>
                    <h2>Add {{ $person }} to a pool</h2>
                    <button type="button" aria-label="Close" @click="$refs.picker.close()"><flux:icon.x-mark class="size-5"/></button>
                </header>
                <div class="dialog-content em-fields">
                    @if ($general)
                        <p>Only you can see this entry. Leaving the community or closing the application removes this entry and its notes.</p>
                    @else
                    <p>{{ $submission
                        ? 'Only people who can read this application can see this entry and its notes.'
                        : 'The selected company’s hiring team can see this profile and your team note. Your private shortlist notes stay private.' }}</p>
                    @endif
                    <label>Talent pool
                        <select name="destination" x-model="destination" required autofocus>
                            <option value="">Choose a pool</option>
                            @foreach ($destinations as $businessId => $team)
                                @foreach ($team['pools'] as $option)
                                    <option value="{{ $businessId }}:{{ $option->id }}">{{ $team['name'] }} · {{ $option->name }}</option>
                                @endforeach
                                <option value="{{ $businessId }}:new">{{ $team['name'] }} · Create new pool</option>
                            @endforeach
                        </select>
                    </label>
                    <label x-cloak x-show="destination.endsWith(':new')">New pool name
                        <input type="text" name="name" maxlength="60" placeholder="Service technicians" :required="destination.endsWith(':new')" :disabled="!destination.endsWith(':new')">
                    </label>
                    @include('employer.pools.fields', ['item' => null])
                </div>
                <footer>
                    <button type="button" class="em-btn" @click="$refs.picker.close()">Cancel</button>
                    <button class="em-btn primary">Add candidate</button>
                </footer>
            </form>
        </dialog>
    </div>
@endif
