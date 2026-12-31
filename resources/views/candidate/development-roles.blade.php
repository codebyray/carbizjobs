@foreach ($guides as $guide)
    <optgroup label="{{ $guide['name'] }}">
        @foreach ($guide['roles'] as $key => $option)
            <option value="{{ $key }}" @selected($chosen === $key)>{{ $option['title'] }}</option>
        @endforeach
    </optgroup>
@endforeach
