<section class="support-attachments" aria-label="Attachments">
    @foreach ($entry->attachments as $i => $attachment)
        @php
            $url = route($prefix.'file', [$ticket, $entry->id, $i]);
            $preview = in_array($attachment['mime'], \App\Models\SupportMessage::PREVIEW_TYPES, true);
            $image = $preview && str_starts_with($attachment['mime'], 'image/');
            $size = Number::fileSize($attachment['size']);
        @endphp
        <div class="support-file">
            <div class="support-thumbnail">
                @if ($image)
                    <img src="{{ $url }}?preview=1" alt="" loading="lazy">
                @else
                    <flux:icon.document-text class="size-8"/>
                @endif
            </div>
            <div>
                <strong title="{{ $attachment['name'] }}">{{ $attachment['name'] }}</strong>
                <small>{{ $size }}</small>
            </div>
            <div class="support-file-actions">
                @if ($preview)
                    <button type="button" class="em-btn" aria-haspopup="dialog" aria-controls="ticket-preview"
                        data-preview="{{ $url }}?preview=1" data-name="{{ $attachment['name'] }}" data-mime="{{ $attachment['mime'] }}" data-size="{{ $size }}">
                        <flux:icon.eye class="size-4"/> Preview
                    </button>
                @else
                    <small>No preview</small>
                @endif
                <a class="em-btn" href="{{ $url }}" download><flux:icon.arrow-down-tray class="size-4"/> Download</a>
            </div>
        </div>
    @endforeach
</section>
