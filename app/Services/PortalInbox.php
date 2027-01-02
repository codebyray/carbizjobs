<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\ContactRequest;
use App\Models\EmployerQuestion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PortalInbox
{
    public static function unreadThreads(User $viewer): int
    {
        return ContactRequest::conversationsFor($viewer)->archivedFor($viewer, false)
            ->whereHas('messages', fn ($q) => $q->unreadBy($viewer))->count()
            + EmployerQuestion::conversationsFor($viewer)->archivedFor($viewer, false)
                ->whereHas('messages', fn ($q) => $q->unreadBy($viewer))->count();
    }

    public static function bell(User $user): array
    {
        $unreadCount = $user->inbox()->whereNull('read_at')->count();
        $recent = $user->inbox()->limit(4)->get();

        return compact('unreadCount', 'recent');
    }

    public static function announcements(Request $request): array
    {
        $user = $request->user();
        $unread = $request->boolean('unread');
        $announcements = Announcement::visibleTo($user)
            ->when($unread, fn ($q) => $q->unreadFor($user))
            ->withExists(['readers as is_read' => fn ($q) => $q->whereKey($user->id)])
            ->prioritized()->paginate(10)->withPath(route('announcements.index'))->appends($request->only('unread'));

        return compact('announcements', 'unread');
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
        $folder = $request->validate(['folder' => 'sometimes|in:inbox,unread,archived,questions'])['folder'] ?? 'inbox';
        $unread = fn ($q) => $q->unreadBy($viewer);
        // Page the two kinds together without exposing a candidate profile through a question.
        $contacts = ContactRequest::conversationsFor($viewer)->archivedFor($viewer, $folder === 'archived')
            ->when($folder === 'unread', fn ($q) => $q->whereHas('messages', $unread));
        $questions = EmployerQuestion::conversationsFor($viewer)->archivedFor($viewer, $folder === 'archived')
            ->when($folder === 'unread', fn ($q) => $q->whereHas('messages', $unread));
        $rows = (clone $questions)->selectRaw("id, updated_at, 'question' as kind")->toBase();
        if ($folder !== 'questions') {
            $rows->unionAll((clone $contacts)->selectRaw("id, updated_at, 'contact' as kind")->toBase());
        }
        $threads = DB::query()->fromSub($rows, 'conversations')
            ->orderByDesc('updated_at')->orderByDesc('id')->orderBy('kind')->paginate(15)
            ->withPath(route('messages.index'))->appends($request->only('folder'));
        $models = [];
        foreach (['contact' => $contacts, 'question' => $questions] as $kind => $query) {
            $ids = $threads->getCollection()->where('kind', $kind)->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            if ($kind === 'contact') {
                $query->with(['profile:id,user_id,display_name,handle', 'company.ownerIdentity', 'recruiter' => fn ($q) => $q->forRecipient($viewer->id)]);
            } else {
                $query->with(['company', 'job']);
            }
            $models[$kind] = $query->whereKey($ids)->with('latestMessage')
                ->withCount(['messages as unread_count' => $unread])->get()->keyBy('id');
        }
        $threads->setCollection($threads->getCollection()->map(fn ($row) => $models[$row->kind][$row->id] ?? null)->filter()->values());

        return compact('threads', 'folder', 'viewer');
    }
}
