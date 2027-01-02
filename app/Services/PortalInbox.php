<?php

namespace App\Services;

use App\Models\ContactRequest;
use App\Models\User;
use Illuminate\Http\Request;

final class PortalInbox
{
    public static function unreadThreads(User $viewer): int
    {
        return ContactRequest::conversationsFor($viewer)->archivedFor($viewer, false)
            ->whereHas('messages', fn ($q) => $q->unreadBy($viewer))->count();
    }

    public static function bell(User $user): array
    {
        $unreadCount = $user->inbox()->whereNull('read_at')->count();
        $recent = $user->inbox()->limit(4)->get();

        return compact('unreadCount', 'recent');
    }

    public static function notifications(Request $request): array
    {
        $unread = $request->boolean('unread');
        $notices = $request->user()->inbox()->when($unread, fn ($q) => $q->whereNull('read_at'))
            ->paginate(15)->withPath(route('notifications.index'))->appends($request->only('unread'));

        return compact('notices', 'unread');
    }

    public static function conversations(Request $request): array
    {
        $viewer = $request->user();
        $folder = $request->validate(['folder' => 'sometimes|in:inbox,unread,archived'])['folder'] ?? 'inbox';
        $unread = fn ($q) => $q->unreadBy($viewer);
        $threads = ContactRequest::conversationsFor($viewer)
            ->archivedFor($viewer, $folder === 'archived')
            ->when($folder === 'unread', fn ($q) => $q->whereHas('messages', $unread))
            ->with(['profile:id,user_id,display_name,handle', 'company.ownerIdentity', 'recruiter' => fn ($q) => $q->forRecipient($viewer->id), 'latestMessage'])
            ->withCount(['messages as unread_count' => $unread])
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)
            ->withPath(route('messages.index'))->appends($request->only('folder'));

        return compact('threads', 'folder', 'viewer');
    }
}
