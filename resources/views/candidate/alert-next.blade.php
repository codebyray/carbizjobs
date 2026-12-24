@if (!$compact && $alert->is_enabled && $alert->next_check_at && $alert->frequency !== 'instant')
    <p>Next check · {{ $alert->next_check_at->copy()->setTimezone($alert->timezone ?? 'UTC')->format('M j, g:i A T') }}</p>
@endif
