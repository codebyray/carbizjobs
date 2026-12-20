@props(['quality', 'label'])
<span @class(['quality-badge', 'complete' => !$quality->missing])>
    <span aria-hidden="true" style="--completion: {{ $quality->score }}%"></span>
    {{ $label }} {{ $quality->score }}% complete
</span>
