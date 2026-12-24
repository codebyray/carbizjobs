@if ($tools->companies->count() > 1)
    <form class="em-row" method="get" action="{{ $action }}">
        @foreach ($keep as $key => $value)
            @if ($key !== 'company' && filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
        @endforeach
        <label class="text-sm font-semibold" for="tools-company">Company plan</label>
        <select name="company" id="tools-company" onchange="this.form.requestSubmit()">
            @foreach ($tools->companies as $option)
                <option value="{{ $option->id }}" @selected($tools->company->is($option))>{{ $option->name }}</option>
            @endforeach
        </select>
        <noscript><button class="em-btn">Switch</button></noscript>
    </form>
@elseif ($tools->company)
    <span class="plan-pill">{{ $tools->company->name }} · {{ $tools->access->plan->name }}</span>
@endif
