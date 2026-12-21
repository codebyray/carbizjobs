@if ($document['format'] !== 'doc')
    <button type="button" class="em-btn compact primary" aria-haspopup="dialog" aria-controls="{{ $dialogId ?? 'application-preview' }}"
            data-preview="{{ $url }}?preview=1" data-download="{{ $url }}" data-name="{{ $document['filename'] }}"
            data-mime="{{ $document['format'] === 'pdf' ? 'application/pdf' : 'text/plain' }}"
            data-size="{{ Number::fileSize($document['size']) }}">
        <flux:icon.eye class="size-4"/> Preview
    </button>
@endif
<a @class(['em-btn compact', 'primary' => $document['format'] === 'doc']) href="{{ $url }}" download><flux:icon.arrow-down-tray class="size-4"/> Download</a>
