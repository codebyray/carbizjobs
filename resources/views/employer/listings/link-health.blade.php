@if ($listing->isSample())
    <span class="em-badge draft">{{ $listing->acceptsOnSite() ? 'Sample · Quick Apply' : 'Sample' }}</span>
@elseif ($listing->acceptsOnSite())
    <span class="em-badge published">Quick Apply</span>
@elseif ($listing->link_checked_at)
    <span class="em-badge {{ match ($listing->link_health) { 'broken' => 'rejected', 'healthy' => 'published', default => 'pending' } }}">
        {{ match ($listing->link_health) { 'broken' => 'Broken link', 'healthy' => 'Link reachable', default => 'Unverified link' } }}
        @if ($listing->link_http_status) · {{ $listing->link_http_status }}@endif
    </span>
    <span class="text-xs">Checked {{ $listing->link_checked_at->diffForHumans() }}</span>
@else
    <span class="em-badge draft">Link unchecked</span>
@endif
