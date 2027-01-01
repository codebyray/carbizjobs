@php
    use App\Support\EarlyCareer;

    $stage = old('career_stage', $profile->career_stage);
    $submitted = session()->hasOldInput('career_stage');
    $value = static function ($key) use ($profile) {
        $input = old($key, $profile->$key);

        return is_string($input) ? $input : '';
    };
@endphp
<section class="em-card em-fields min-w-0" id="early-career" x-data="{ stage: @js(is_string($stage) ? $stage : '') }">
    <div>
        <h2 class="flex items-center gap-2"><flux:icon.academic-cap class="size-5 text-[var(--blue)]"/> Students and early careers</h2>
        <p class="mt-2">Starting out or changing careers? Show what you’ve practiced and the kind of opportunity you want. Your choices also help personalize job recommendations. No work history is required.</p>
    </div>
    <label>Career stage (optional)
        <select name="career_stage" x-model="stage">
            <option value="">Leave this section off my profile</option>
            @foreach (EarlyCareer::STAGES as $key => $label)
                <option value="{{ $key }}" @selected($stage === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @error('career_stage') <small class="text-[var(--danger)]">{{ $message }}</small> @enderror
    </label>
    @if ($profile->career_stage)
        <p x-cloak x-show="!stage" class="rounded-lg bg-[var(--soft)] p-3" role="status">Saving will remove your early career details, including your school and preferences. Choose a career stage to keep them.</p>
    @endif
    <fieldset class="grid min-w-0 gap-5" x-show="stage" x-cloak :disabled="!stage">
        <legend class="sr-only">Early career details</legend>
        <p class="rounded-xl bg-[var(--soft)] p-4 text-sm">These details follow your profile visibility. Your school name stays hidden unless you choose to share it. Leave any other detail blank to keep it off your profile.</p>
        <div class="em-pair">
            <label>School or training provider
                <input name="school_name" value="{{ $value('school_name') }}" maxlength="150" placeholder="School name">
                @error('school_name') <small class="text-[var(--danger)]">{{ $message }}</small> @enderror
            </label>
            <label>Program or area of study
                <input name="training_program" value="{{ $value('training_program') }}" maxlength="150" placeholder="Automotive technology">
                @error('training_program') <small class="text-[var(--danger)]">{{ $message }}</small> @enderror
            </label>
        </div>
        <label class="em-check">
            <input type="checkbox" name="show_school" value="1" @checked(old('show_school', !$submitted && $profile->show_school))>
            Show my school name on my profile
        </label>
        <div class="em-pair">
            @foreach (['graduation_month' => 'Graduation or expected graduation', 'available_from' => 'Available to start'] as $key => $label)
                <label>{{ $label }}
                    <input type="month" name="{{ $key }}" value="{{ $value($key) }}" min="1900-01" max="2099-12" placeholder="YYYY-MM">
                    @error($key) <small class="text-[var(--danger)]">{{ $message }}</small> @enderror
                </label>
            @endforeach
        </div>
        <div class="grid gap-3 border-t border-[var(--line)] pt-4">
            <h3 class="font-bold">Hands-on training</h3>
            <p class="text-sm">Separate items with commas. Include up to 20 per field, with up to 80 characters each.</p>
            <label>Practical skills
                <textarea name="practical_skills" maxlength="1000" rows="2" placeholder="Brake inspections, tire balancing, reading wiring diagrams">{{ $value('practical_skills') }}</textarea>
                @error('practical_skills') <small class="text-[var(--danger)]">{{ $message }}</small> @enderror
            </label>
            <label>Certifications in progress
                <input name="certifications_in_progress" maxlength="1000" value="{{ $value('certifications_in_progress') }}" placeholder="ASE A5 Brakes, ASE A6 Electrical">
                <small>These appear as in progress. Add credentials you earn under Certifications.</small>
                @error('certifications_in_progress') <small class="text-[var(--danger)]">{{ $message }}</small> @enderror
            </label>
        </div>
        <div class="em-pair border-t border-[var(--line)] pt-4">
            @foreach (['opportunity_types' => ['Opportunities I want', EarlyCareer::OPPORTUNITIES], 'schedule_preferences' => ['When I can work', EarlyCareer::SCHEDULES]] as $key => [$label, $options])
                @php($selected = (array) old($key, $submitted ? [] : $profile->$key))
                <fieldset>
                    <legend class="mb-3 font-bold">{{ $label }}</legend>
                    <div class="grid gap-3">
                        @foreach ($options as $code => $text)
                            <label class="em-check">
                                <input type="checkbox" name="{{ $key }}[]" value="{{ $code }}" @checked(in_array($code, $selected, true))>
                                {{ $text }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        <a class="em-link inline-flex items-center gap-1" href="{{ route('apprenticeships.index') }}" target="_blank" rel="noopener">
            Explore apprenticeships and trainee jobs <flux:icon.arrow-up-right class="size-4"/>
        </a>
    </fieldset>
</section>
