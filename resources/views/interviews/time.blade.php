<time datetime="{{ $time->toIso8601String() }}" x-data
      x-init="const d = new Date($el.dateTime); const zone = Intl.DateTimeFormat().resolvedOptions().timeZone; if (zone !== $el.dataset.zone) $refs.local.textContent = 'Your time · ' + d.toLocaleString('en-US', {weekday:'short',month:'short',day:'numeric',hour:'numeric',minute:'2-digit',timeZoneName:'short'})"
      data-zone="{{ $meeting->timezone }}">
    <strong>{{ $time->setTimezone($meeting->timezone)->format('D, M j, Y · g:i A T') }}</strong>
    <small class="block" x-ref="local"></small>
</time>
