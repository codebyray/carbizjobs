<label>Additional interviewer
    <select name="seat">
        <option value="">Just me</option>
        @foreach ($seats as $seat)
            <option value="{{ $seat->id }}" @selected(old('seat', $meeting->interviewer_id ?? null) == $seat->id)>{{ $seat->user->name }}</option>
        @endforeach
    </select>
</label>
