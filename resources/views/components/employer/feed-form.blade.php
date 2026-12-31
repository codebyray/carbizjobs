@props(['companies' => null, 'feed' => null])
<form method="POST" action="{{ route('employer.feeds.save') }}" class="em-fields"
      data-confirm="{{ $feed ? 'Sync will stop until staff approve the updated settings. Existing jobs keep their closing dates.' : 'Staff will review both domains before the first import. Once approved, this feed will sync every six hours.' }}">
    @csrf
    <input type="hidden" name="revision" value="{{ $feed?->revision ?? 0 }}">
    @if ($feed)
        <input type="hidden" name="company" value="{{ $feed->employer_id }}">
    @else
        <label>Company
            <select name="company" required>
                @foreach ($companies as $company)
                    <option value="{{ $company->id }}" @selected(old('company') == $company->id)>{{ $company->name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label>Feed format
        <select name="format">
            <option value="json">JSON</option>
            <option value="xml" @selected(old('format', $feed?->format) === 'xml')>XML</option>
        </select>
    </label>
    <label>Feed URL
        <input type="url" name="url" maxlength="1024" required placeholder="https://feeds.example.com/jobs.json"
               value="{{ old('url', $feed?->url) }}" autocomplete="off">
        <small>Use a public HTTPS address without passwords, tokens or query parameters.</small>
    </label>
    <label>Application domain
        <input name="application_host" maxlength="253" required placeholder="careers.example.com" value="{{ old('application_host', $feed?->application_host) }}">
        <small>All application links must use this exact hostname.</small>
    </label>
    <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> Submit for approval</button>
</form>
