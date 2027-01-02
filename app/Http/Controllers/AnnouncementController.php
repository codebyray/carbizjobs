<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Services\PortalInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AnnouncementController
{
    public function index(Request $request): View
    {
        return view('announcements.index', PortalInbox::announcements($request));
    }

    public function panel(Request $request): JsonResponse
    {
        $user = $request->user();
        $visible = Announcement::visibleTo($user);
        $count = (clone $visible)->unreadFor($user)->count();
        $unread = $request->boolean('unread', $count > 0);
        $page = max(1, min(100000, $request->integer('page', 1)));
        $visible->withExists(['readers as is_read' => fn ($q) => $q->whereKey($user->id)]);
        $selected = $request->filled('selected') ? $visible->findOrFail($request->integer('selected')) : null;
        if (! $selected) {
            $visible->when($unread, fn ($q) => $q->unreadFor($user))->prioritized();
            $total = $unread ? $count : (clone $visible)->count();
            $page = min($page, max(1, (int) ceil($total / 10)));
            $posts = $visible->simplePaginate(10, page: $page);
        }

        return response()->json([
            'html' => view('announcements.panel', [
                'selected' => $selected, 'posts' => $posts ?? null, 'unread' => $unread, 'page' => $page, 'count' => $count,
            ])->render(),
            'count' => $count,
            'preview' => $request->boolean('dashboard') ? view('announcements.dashboard')->render() : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function readAll(Request $request): JsonResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($user) {
            Announcement::visibleTo($user)->unreadFor($user)->select('id')->lockForUpdate()
                ->chunkById(250, function ($posts) use ($user) {
                    $now = now();
                    DB::table('announcement_reads')->upsert($posts->map(fn ($post) => [
                        'announcement_id' => $post->id, 'user_id' => $user->id, 'read_at' => $now,
                    ])->all(), ['announcement_id', 'user_id'], ['read_at']);
                });
        });

        return $this->panel($request);
    }

    public function update(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $request->validate(['read' => 'required|boolean', 'revision' => 'required|integer|min:1']);
        $user = $request->user();
        $read = $request->boolean('read');

        DB::transaction(function () use ($request, $id, $user, $read) {
            $announcement = Announcement::visibleTo($user)->lockForUpdate()->findOrFail($id);
            abort_if($announcement->revision !== $request->integer('revision'), 409, 'Announcement changed. Refresh and try again.');

            if ($read) {
                DB::table('announcement_reads')->upsert([
                    'announcement_id' => $announcement->id, 'user_id' => $user->id, 'read_at' => now(),
                ], ['announcement_id', 'user_id'], ['read_at']);
            } else {
                $announcement->readers()->detach($user->id);
            }
        });

        if ($request->expectsJson()) {
            return $this->panel($request);
        }

        return to_route('announcements.index', $request->boolean('unread') ? ['unread' => 1] : [])
            ->with('notice', $read ? 'Announcement marked as read.' : 'Announcement marked as unread.');
    }
}
