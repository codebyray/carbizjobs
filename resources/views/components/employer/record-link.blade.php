@props(['source', 'record'])
<a class="em-btn compact" href="{{ route('employer.'.$source.'.record', $record) }}">
    <flux:icon.identification class="size-4"/> Candidate record
</a>
