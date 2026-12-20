<form role="search" class="help-search" method="GET" action="{{ route('help.index') }}">
    <flux:icon.magnifying-glass class="size-5"/>
    <input type="search" name="q" value="{{ $search ?? '' }}" aria-label="Search help articles" maxlength="120" placeholder="Search help articles">
    @if ($audience ?? null)<input type="hidden" name="audience" value="{{ $audience }}">@endif
    <button class="board-button" type="submit">Search</button>
</form>
