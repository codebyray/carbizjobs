<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Report a job | Car Business Jobs</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="board antialiased">
    <header class="board-header">
        <div class="board-wrap board-nav">
            <a class="board-brand" href="{{ route('home') }}"><img src="{{ asset('images/logo.png') }}" alt="Car Business Jobs"></a>
            <a class="em-link" href="{{ $job->publicUrl() }}">Back to job</a>
        </div>
    </header>
    <main class="employer em-editor px-5 pt-6">
        <div class="em-heading"><div><h1>Report a job</h1><p>{{ $job->title }}</p></div></div>
        @if ($errors->any())<div class="message error" role="alert">{{ $errors->first() }}</div>@endif
        <form class="em-card em-fields" method="POST" action="{{ route('jobs.report.store',[$kind,$job->id]) }}">
            @csrf
            <label>What’s wrong with this job?
                <select name="reason" required>
                    <option value="">Choose a reason</option>
                    @foreach (App\Models\JobReport::REASONS as $value => $label)
                        <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Details (required for other concerns)
                <textarea name="details" maxlength="1000" rows="4">{{ is_string(old('details')) ? old('details') : '' }}</textarea>
            </label>
            <p>Our team will review the listing. Please leave out personal and financial information.</p>
            <div class="em-row">
                <button class="em-btn primary">Send report</button>
                <a class="em-link" href="{{ $job->publicUrl() }}">Cancel</a>
            </div>
        </form>
    </main>
</body>
</html>
