<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Notifications\PortalNotice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class NotificationController
{
    public function index(Request $request): View
    {
        $unread = $request->boolean('unread');
        $notices = $request->user()->inbox()->when($unread, fn ($q) => $q->whereNull('read_at'))->paginate(15)->withQueryString();

        return view('notifications.index', compact('notices', 'unread'));
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $notice = $request->user()->inbox()->findOrFail($id);
        $notice->markAsRead();

        $message = new PortalNotice(NoticeTopic::from($notice->topic), $notice->data);
        if (! $message->isActionable($request->user())) {
            return to_route('notifications.index')->with('notice', 'This item is no longer available or has already been reviewed.');
        }

        return to_route($notice->data['route'], $notice->data['parameters']);
    }

    public function status(Request $request, string $id): RedirectResponse
    {
        $notice = $request->user()->inbox()->findOrFail($id);
        $request->validate(['read' => 'required|boolean']);
        $request->boolean('read') ? $notice->markAsRead() : $notice->markAsUnread();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->inbox()->whereNull('read_at')->reorder()->update(['read_at' => now()]);

        return to_route('notifications.index')->with('notice', 'All notifications marked as read.');
    }

    public function preferences(Request $request): View
    {
        return view('notifications.preferences', ['topics' => NoticeTopic::forUser($request->user())]);
    }

    public function save(Request $request): RedirectResponse
    {
        $user = $request->user();
        $topics = NoticeTopic::forUser($user);
        abort_if(! $topics, 403);
        $request->validate([
            'channels' => ['sometimes', 'array:'.implode(',', array_column($topics, 'value'))],
            'channels.*' => ['array:inbox,mail'],
            'channels.*.*' => ['boolean'],
        ]);
        $values = $user->notification_preferences ?? [];
        foreach ($topics as $topic) {
            foreach (['inbox', 'mail'] as $channel) {
                $values[$topic->value][$channel] = $request->boolean("channels.$topic->value.$channel");
            }
        }
        $user->notification_preferences = $values;
        $user->save();

        return to_route('notifications.preferences')->with('notice', 'Notification preferences saved.');
    }
}
