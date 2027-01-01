<section class="em-card em-fields scroll-mt-24" id="programs">
    <h2>Automotive programs</h2>
    <p>Published programs are searchable in the school directory.</p>
    @foreach ($school->programs->concat([null]) as $program)
        @php($editing = $errors->hasAny(['name','months','format','credential','description','url']) && (int) old('editing') === (int) $program?->id)
        <details class="border-t border-[var(--line)] pt-4" @if ($editing) open @endif>
            <summary class="cursor-pointer font-bold text-[var(--blue)]">{{ $program ? 'Edit · '.$program->name : 'Add program' }}</summary>
            <form class="mt-4 grid gap-4" method="post" action="{{ $program ? route('employer.schools.programs.manage',[$school,$program]) : route('employer.schools.programs.store',$school) }}" data-confirm="Publish these program details on {{ $school->name }}’s public page.">
                @csrf
                @if ($program) @method('PUT') @endif
                <input type="hidden" name="editing" value="{{ $program?->id }}">
                <div class="em-pair">
                    <label>Program name<input required name="name" maxlength="120" placeholder="Automotive technology" value="{{ $editing ? old('name') : $program?->name }}"></label>
                    <label>Credential<input required name="credential" maxlength="80" placeholder="Certificate, diploma or degree" value="{{ $editing ? old('credential') : $program?->credential }}"></label>
                    <label>Length in months<input type="number" required name="months" min="1" max="120" value="{{ $editing ? old('months') : $program?->months }}"></label>
                    <label>Format<select name="format">
                        @foreach (\App\Models\TradeSchool::FORMATS as $format)
                            <option @selected(($editing ? old('format') : $program?->format) === $format)>{{ $format }}</option>
                        @endforeach
                    </select></label>
                </div>
                <label>What students learn<textarea required name="description" rows="3" maxlength="1000">{{ $editing ? old('description') : $program?->description }}</textarea></label>
                <label>Program website (optional)<input type="url" name="url" maxlength="500" value="{{ $editing ? old('url') : $program?->url }}"></label>
                <div><button class="em-btn primary">Publish program</button></div>
            </form>
            @if ($program)
                <form class="mt-3" method="post" action="{{ route('employer.schools.programs.manage',[$school,$program]) }}" data-confirm="Delete {{ $program->name }} from the directory.">
                    @csrf @method('DELETE')
                    <button class="em-btn danger compact">Remove program</button>
                </form>
            @endif
        </details>
    @endforeach
</section>
