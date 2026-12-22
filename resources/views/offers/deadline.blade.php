<div class="iv-callout">
    <div class="em-kicker">Response deadline</div>
    <strong>{{ $letter->expires_at->subSecond()->setTimezone($letter->terms['fields']['zone'])->format('M j, Y · g:i A T') }}</strong>
    <small>{{ \App\Services\InterviewTimes::zones()[$letter->terms['fields']['zone']] }}</small>
</div>
