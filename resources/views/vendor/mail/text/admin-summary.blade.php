@props(['sections', 'opportunity', 'reviews', 'health', 'checked'])
Change compared with the previous week
@foreach ($sections as $heading => $metrics)

{{ $heading }}
@foreach ($metrics as $metric)
{{ $metric['label'] }} · {{ $metric['value'] }} ({{ $metric['change'] }})
@endforeach
@if ($heading === 'Search demand' && $opportunity)
Search gap · {{ $opportunity }}
@endif
@endforeach
Conversions follow visits through the reporting week’s end. Referrals count separately.
@isset($sections['Acquisition and referrals']['signupCost'])
Costs cover only campaign dates with recorded spend.
@endisset
Launch invitation and setup progress is current. Rate changes use percentage points (pp).
@isset($sections['Upgrade revenue'])
Net revenue is gross sales less refunds, before fees. Partner revenue is separate.
@endisset

@if ($reviews || $health)
Current priorities · Checked {{ $checked }}
@foreach ($reviews as [$label, $count, $url])
{{ $label }} · {{ number_format($count) }} · {{ $url }}
@endforeach
@if ($health)
Platform health · {{ $health['count'] ? $health['count'].' '.Str::plural('warning', $health['count']) : 'No active warnings' }}
@foreach ($health['items'] as $issue)
{{ $issue }}
@endforeach
{{ route('admin.analytics.health') }}
@endif
@endif
