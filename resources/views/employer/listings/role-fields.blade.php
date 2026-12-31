<label class="em-check">
    <input type="checkbox" name="is_confidential" value="1" @checked(old('is_confidential', ! session()->hasOldInput() && $listing->is_confidential))>
    Hide company name and logo on the job board
</label>
<label>Job title<input name="title" maxlength="150" required placeholder="Automotive Technician" value="{{ old('title', $listing->title) }}"></label>
<div class="em-pair">
    <label>Job category
        <select name="job_category_id" required>
            <option value="">Select a category</option>
            @foreach ($departments as $department)
                <optgroup label="{{ $department->name }}">
                    @foreach ($department->categories as $category)
                        <option value="{{ $category->id }}" @selected(old('job_category_id', $listing->job_category_id) == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </label>
    <label>Employment type
        <select name="employment_type_id" required>
            <option value="">Select a type</option>
            @foreach ($types as $type)
                <option value="{{ $type->id }}" @selected(old('employment_type_id', $listing->employment_type_id) == $type->id)>{{ $type->name }}</option>
            @endforeach
        </select>
    </label>
</div>
<label id="job-summary">Summary (optional)<textarea name="summary" rows="2" maxlength="500" placeholder="What makes this role a good opportunity?">{{ old('summary', $listing->summary) }}</textarea>
    @if ($listing instanceof \App\Models\JobListing) <small x-text="wordHint('summary')"></small> @endif
</label>
<label id="job-description">Description (optional)<textarea name="description" rows="6" maxlength="15000" placeholder="Responsibilities, schedule and qualifications">{{ old('description', $listing->description) }}</textarea>
    @if ($listing instanceof \App\Models\JobListing) <small x-text="wordHint('description')"></small> @endif
</label>
<div @if ($ideas) x-data="{ perks: '', append(idea) { return [this.perks.trimEnd(), idea].filter(Boolean).join('\n') } }" @endif>
    <label id="job-benefits">Benefits for this role (optional)
        <textarea name="benefits" rows="3" maxlength="1500" @if ($ideas) x-model.fill="perks" @endif placeholder="Paid ASE training&#10;Tool allowance&#10;Health coverage">{{ old('benefits', $listing->benefits) }}</textarea>
        <small>List one benefit per line. Include only benefits available for this position.</small>
    </label>
    @if ($ideas)
        <div x-cloak class="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="Suggested benefits">
            @foreach ($ideas as $idea)
                <button type="button" class="em-btn compact"
                        :disabled="perks.split('\n').some(line => line.trim() === @js($idea)) || append(@js($idea)).length > 1500"
                        @click="perks = append(@js($idea)); $nextTick(() => $dispatch('input'))">
                    <flux:icon.plus class="size-4"/> {{ $idea }}
                </button>
            @endforeach
        </div>
    @endif
</div>
@include('employer.listings.automotive-fields')
