<form class="em-fields" method="post" action="{{ route($prefix.'submit', $company) }}" enctype="multipart/form-data"
      data-confirm="Submit {{ $company->name }} for {{ $method === 'manual' ? 'manual review' : 'verification' }}? This shares your evidence with authorized reviewers.">
    @csrf
    <input type="hidden" name="method" value="{{ $method }}">
    @if ($method === 'domain')
        <input type="hidden" name="verification" value="{{ $checking->id }}">
    @endif
    <label>Business details {{ $method === 'manual' ? '(required)' : '(optional)' }}
        <textarea name="statement" rows="4" minlength="10" maxlength="1500" @required($method === 'manual') placeholder="Your role, shop location and a public business listing or phone number">{{ old('method') === $method ? old('statement') : '' }}</textarea>
    </label>
    <label>Supporting document (optional)
        <input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg">
    </label>
    <small>Upload a redacted business license or registration, up to 3 MB as PDF, PNG or JPEG. Leave out personal IDs, tax numbers and financial details. We delete the evidence after a decision or withdrawal.</small>
    <label class="em-check"><input type="checkbox" name="consent" value="1" required> I represent this business and consent to private review of the information I submit.</label>
    <div><button class="em-btn primary"><flux:icon.shield-check class="size-4"/> {{ $method === 'manual' ? 'Request manual review' : 'Submit for verification' }}</button></div>
</form>
