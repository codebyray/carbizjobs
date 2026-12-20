@props(['boardQuery' => []])
<footer class="board-footer">
    <div class="board-wrap">
        <a href="{{ route('home') }}"><img src="{{ asset('images/logo_white.png') }}" width="210" height="30" alt="Car Business Jobs"></a>
        <a href="{{ App\Support\JobSearch::url($boardQuery) }}">Find jobs</a>
        <a href="{{ route('companies.index') }}">Companies</a>
        <a href="{{ route('employers') }}">For employers</a>
        <a href="{{ route('help.index') }}">Help Center</a>
        @guest <a href="{{ route('register', request()->routeIs('employers') ? ['role' => 'employer'] : []) }}">Create account</a> @endguest
        <span>© {{ now()->year }} Car Business Jobs</span>
    </div>
</footer>
