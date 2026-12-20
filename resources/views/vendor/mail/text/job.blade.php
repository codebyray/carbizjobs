@props(['match'])
{{ $match['title'] }}
{{ $match['company'] }} · {{ $match['place'] }}
@if ($match['source'])
via {{ $match['source'] }}{{ $match['affiliate'] ? ' · Sponsored. We may earn a referral fee.' : '' }}
@endif
{{ $match['url'] }}
