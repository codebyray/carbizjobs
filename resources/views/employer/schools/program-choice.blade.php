<label>Program for job alerts
    <select name="school_program_id">
        <option value="">School-wide only</option>
        @foreach ($school->programs as $program)
            <option value="{{ $program->id }}" @selected($program->id === $selectedProgram)>{{ $program->name }}</option>
        @endforeach
    </select>
    <small>All school alerts include this job. Choose a program to include its subscribers too.</small>
</label>
