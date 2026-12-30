@props(['title', 'description', 'canonical', 'indexable' => true, 'image' => null])
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title }} | Car Business Jobs</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $canonical }}">
@unless ($indexable && config('app.public_indexing'))
    <meta name="robots" content="noindex, follow">
@endunless
<meta property="og:type" content="website">
<meta property="og:site_name" content="Car Business Jobs">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $image ?: asset('images/automotive.webp') }}">
