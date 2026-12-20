@if (session('followCompany'))
    <div role="status" class="follow-message">
        {{ session('notice') }} <a href="{{ route('candidate.following.index') }}">Manage follows</a>
    </div>
@endif
