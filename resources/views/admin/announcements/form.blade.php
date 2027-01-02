@php
    use App\Models\Announcement;
    $editing = $announcement->exists;
    $heading = $editing ? 'Edit announcement' : 'New announcement';
    $index = route('admin.announcements.index');
    $enabled = old('enabled', (int) $announcement->enabled);
@endphp
<x-employer.layout :title="$heading">
    <a class="em-link" href="{{ $index }}">← Announcements</a>
    <div class="em-heading">
        <div>
            <h1>{{ $heading }}</h1>
            <p>Only signed-in members in the selected audience will see this update.</p>
        </div>
    </div>
    <form method="POST" action="{{ $editing ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}"
        class="announcement-editor" x-data="{ headline: '', message: '', tone: '', audience: '', publishing: '' }">
        @csrf
        @if ($editing)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $announcement->revision) }}">
        @endif
        <section class="em-card em-fields">
            <h2>Message</h2>
            <div class="em-pair">
                <label>Audience
                    <select name="audience" x-model.fill="audience" required>
                        <option value="">Choose who will see this</option>
                        @foreach (Announcement::AUDIENCES as $value => $label)
                            <option value="{{ $value }}" @selected(old('audience', $announcement->audience) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Priority
                    <select name="severity" x-model.fill="tone" required>
                        @foreach (Announcement::SEVERITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('severity', $announcement->severity ?? 'info') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label>Title
                <input name="title" x-model.fill="headline" value="{{ old('title', $announcement->title) }}" required maxlength="120" placeholder="For example, scheduled maintenance">
            </label>
            <label>Announcement
                <textarea name="body" x-model.fill="message" required maxlength="4000" rows="6" placeholder="What is changing, when, and what should members do?">{{ old('body', $announcement->body) }}</textarea>
                <small>Plain text only. Up to 4,000 characters.</small>
            </label>
            <h2>Publication</h2>
            <label>Visibility
                <select name="enabled" x-model.fill="publishing" required>
                    <option value="0" @selected(! $enabled)>Unpublished — hidden from members</option>
                    <option value="1" @selected($enabled)>Publish now or at the scheduled start</option>
                </select>
            </label>
            <p>Times are in UTC. Leave the start blank to publish immediately and the end blank to keep it visible.</p>
            <div class="em-pair">
                @foreach (['starts_at' => 'Starts', 'ends_at' => 'Ends'] as $name => $label)
                    <x-date-time :id="$name" :name="$name" :label="$label" zone="UTC" :required="false" :value="old($name, $announcement->{$name}?->format('Y-m-d\TH:i'))"/>
                @endforeach
            </div>
            @if ($editing)
                <small>Changing the audience, priority, title or message marks the announcement unread again. Change only visibility or dates to preserve read status.</small>
            @endif
            <div class="em-row">
                <button class="em-btn primary" x-text="publishing === '1' ? 'Save and publish' : 'Save unpublished'">Save announcement</button>
                <a class="em-link" href="{{ $index }}">Cancel</a>
            </div>
        </section>
        <aside class="em-card em-fields" aria-label="Announcement preview" x-cloak>
            <h2>Member preview</h2>
            <article class="announcement-box" :data-severity="tone">
                <span class="announcement-kind"><flux:icon.megaphone class="size-4"/> <span x-text="({{ Js::from(Announcement::SEVERITIES) }})[tone]"></span></span>
                <h2 class="my-2" x-text="headline || 'Announcement title'"></h2>
                <p class="whitespace-pre-wrap" x-text="message || 'Your announcement will appear here.'"></p>
            </article>
            <p x-text="({{ Js::from(Announcement::AUDIENCES) }})[audience] || 'Choose an audience to continue.'"></p>
            <small>Members see unread updates on their dashboard and can revisit them under Announcements. No email or device notification is sent.</small>
        </aside>
    </form>
</x-employer.layout>
