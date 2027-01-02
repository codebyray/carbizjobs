@php
    use App\Models\Announcement;
    $status = $filters['status'] ?? '';
    $audience = $filters['audience'] ?? '';
@endphp
<x-employer.layout title="Announcements">
    <div class="em-heading">
        <div>
            <h1>Announcements</h1>
            <p>Share updates with employers and candidates in their portal.</p>
        </div>
        <div class="em-row">
            @can('audit.view')
                <a class="em-btn" href="{{ route('admin.audit.index', ['area' => 'Announcements']) }}"><flux:icon.clock class="size-4"/> Audit log</a>
            @endcan
            <a class="em-btn primary" href="{{ route('admin.announcements.create') }}"><flux:icon.plus class="size-4"/> New announcement</a>
        </div>
    </div>
    <nav class="em-tabs" aria-label="Announcement status">
        @foreach (['' => 'All'] + Announcement::STATUSES as $value => $label)
            <a href="{{ route('admin.announcements.index', array_filter(['status' => $value] + $filters)) }}" @if ($status === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.megaphone class="size-5"/> {{ Announcement::STATUSES[$status] ?? 'All announcements' }}</h2>
            <span>{{ number_format($announcements->total()) }} {{ Str::plural('announcement', $announcements->total()) }}</span>
        </header>
        <form class="portal-filter" method="GET" role="search">
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <label>
                <flux:icon.magnifying-glass class="size-5"/>
                <input type="search" aria-label="Search by title" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Search by title">
            </label>
            <select name="audience" aria-label="Filter by audience">
                <option value="">Any audience</option>
                @foreach (Announcement::AUDIENCES as $value => $label)
                    <option value="{{ $value }}" @selected($audience === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="em-btn primary">Filter</button>
            @if ($filters)<a class="em-link" href="{{ route('admin.announcements.index') }}">Reset</a>@endif
        </form>
        @forelse ($announcements as $post)
            @php($state = $post->status())
            <article class="announcement-row">
                <div class="min-w-0">
                    <div class="em-row">
                        <span class="em-badge {{ ['live' => 'active', 'scheduled' => 'pending', 'inactive' => 'draft', 'expired' => 'suspended'][$state] }}">{{ Announcement::STATUSES[$state] }}</span>
                        <span class="announcement-kind" data-severity="{{ $post->severity }}">{{ Announcement::SEVERITIES[$post->severity] }}</span>
                        <small>{{ Announcement::AUDIENCES[$post->audience] }}</small>
                    </div>
                    <h2 class="my-2">{{ $post->title }}</h2>
                    <p>{{ Str::limit($post->body, 160) }}</p>
                    <small class="block mt-2">
                        {{ $post->starts_at ? 'Starts '.$post->starts_at->format('M j, Y · H:i').' UTC' : 'Starts on publication' }}
                        · {{ $post->ends_at ? 'Ends '.$post->ends_at->format('M j, Y · H:i').' UTC' : 'No end date' }}
                        · {{ number_format($post->readers_count) }} marked read
                    </small>
                </div>
                <div class="em-row">
                    <a class="em-btn compact" href="{{ route('admin.announcements.edit', $post) }}"><flux:icon.pencil-square class="size-4"/> Edit</a>
                    <form method="POST" action="{{ route('admin.announcements.destroy', $post) }}" data-confirm="Delete “{{ $post->title }}” and remove it from all portals? This cannot be undone.">
                        @csrf @method('DELETE')
                        <input type="hidden" name="revision" value="{{ $post->revision }}">
                        <button class="em-link" style="color:var(--negative)">Delete</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="em-empty">
                <flux:icon.megaphone class="size-8"/>
                <h2>{{ $filters ? 'No matching announcements' : 'No announcements yet' }}</h2>
                <p>{{ $filters ? 'Try another audience or status.' : 'Create an update now and choose when it appears.' }}</p>
            </div>
        @endforelse
    </section>
    {{ $announcements->links() }}
</x-employer.layout>
