@props(['modal' => false])
<label>What’s wrong with this job?
    <select name="reason" required aria-describedby="reason-error" @if ($modal) autofocus @elseif ($errors->has('reason')) aria-invalid="true" @endif>
        <option value="">Choose a reason</option>
        @foreach (App\Models\JobReport::REASONS as $value => $label)
            <option value="{{ $value }}" @selected(! $modal && old('reason') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <span id="reason-error" class="block mt-1 text-red-700 empty:hidden" role="alert">{{ $modal ? '' : $errors->first('reason') }}</span>
</label>
<label>Details (required for other concerns)
    <textarea name="details" maxlength="1000" rows="4" aria-describedby="details-error" @if (! $modal && $errors->has('details')) aria-invalid="true" @endif>{{ ! $modal && is_string(old('details')) ? old('details') : '' }}</textarea>
    <span id="details-error" class="block mt-1 text-red-700 empty:hidden" role="alert">{{ $modal ? '' : $errors->first('details') }}</span>
</label>
<p class="text-sm">Our team will review the listing. Please leave out personal and financial information.</p>
