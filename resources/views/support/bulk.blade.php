<form id="support-bulk" class="support-bulk" method="POST" action="{{ route('admin.support.bulk') }}"
    data-confirm="Apply these assignment and priority changes?" :data-confirm="'Apply the selected changes to ' + selected.length + ' request(s)? Assigned staff may be notified.'">
    @csrf
    @method('PATCH')
    <label>
        <input type="checkbox" :checked="selected.length === {{ $tickets->count() }}" :indeterminate="selected.length > 0 && selected.length < {{ $tickets->count() }}"
            @change="selected = $event.target.checked ? Array.from($el.form.elements).filter(el => el.name === 'tickets[]').map(el => el.value) : []">
        <span x-text="selected.length ? selected.length + ' selected' : 'Select page'">Select page</span>
    </label>
    <div x-show="selected.length" x-cloak class="em-row">
        <select name="assignee" aria-label="Assign selected requests" x-model="assignee">
            <option value="">Keep assignee</option>
            <option value="0">Unassign</option>
            @foreach ($agents as $agent)
                <option value="{{ $agent->id }}">Assign to {{ $agent->name }}{{ $agent->is(auth()->user()) ? ' (you)' : '' }}</option>
            @endforeach
        </select>
        <select name="priority" aria-label="Set selected priority" x-model="priority">
            <option value="">Keep priority</option>
            @foreach (\App\Models\SupportTicket::PRIORITIES as $key => $label)
                <option value="{{ $key }}">{{ $label }} priority</option>
            @endforeach
        </select>
        <button class="em-btn primary" type="submit" :disabled="!assignee && !priority">Apply changes</button>
    </div>
</form>
