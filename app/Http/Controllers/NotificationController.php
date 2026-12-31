<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\PushDevice;
use App\Notifications\PortalNotice;
use App\Services\PortalInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class NotificationController
{
    public function index(Request $request): View
    {
        return view('notifications.index', PortalInbox::notifications($request));
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $notice = $request->user()->inbox()->findOrFail($id);
        $notice->markAsRead();
        PortalChanged::notify($request->user());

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
        PortalChanged::notify($request->user());

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->inbox()->whereNull('read_at')->reorder()->update(['read_at' => now()]);
        PortalChanged::notify($request->user());

        return to_route('notifications.index')->with('notice', 'All notifications marked as read.');
    }

    public function preferences(Request $request): View
    {
        $user = $request->user();
        $push = config('fortify.domain') === $request->getHost() && PushDevice::eligible($user);

        return view('notifications.preferences', [
            'topics' => NoticeTopic::forUser($user),
            'push' => $push,
            'devices' => $push ? PushDevice::where('user_id', $user->id)->latest()->get() : collect(),
            'choices' => $push ? PushDevice::choices($user) : [],
        ]);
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
