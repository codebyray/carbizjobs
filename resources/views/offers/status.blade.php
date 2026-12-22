<span @class(['em-badge', match ($state) {
    'accepted', 'hired' => 'active', 'pending' => 'pending', 'declined', 'withdrawn' => 'rejected', default => 'draft',
}])>{{ $state === 'pending' ? 'Awaiting response' : ucfirst($state) }}</span>
