@props(['review' => false])
@php
    $slug = $review ? 'listing-review' : 'post-a-job';
    $help = \App\Models\HelpArticle::published()->whereSlug($slug)->exists()
        ? route('help.article', $slug)
        : route('help.index', ['audience' => 'employer']);
@endphp
<a class="em-link setup-help" href="{{ $help }}" target="_blank" rel="noopener">
    <flux:icon.question-mark-circle class="size-4"/>
    {{ $review ? 'How review works' : 'Posting guide' }}
    <flux:icon.arrow-up-right class="size-3"/><span class="sr-only"> (opens in a new tab)</span>
</a>
