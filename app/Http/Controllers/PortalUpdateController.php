<?php

namespace App\Http\Controllers;

use App\Events\PortalChanged;
use App\Models\Announcement;
use App\Models\User;
use App\Services\CandidateActions;
use App\Services\CandidateDashboard;
use App\Services\EmployerActions;
use App\Services\PortalInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

final class PortalUpdateController
{
    public function authorize(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(PortalChanged::enabled() && PortalChanged::eligible($user), 403);
        $request->validate(['socket_id' => ['required', 'string', 'max:50', 'regex:/^\d+\.\d+$/D']]);
        abort_unless($request->input('channel_name') === 'private-'.PortalChanged::channel($user), 403);

        Broadcast::channel('portal.{key}', fn (User $member, string $key) => hash_equals(PortalChanged::channel($member), 'portal.'.$key));

        return response()->json(Broadcast::auth($request));
    }

    public function state(Request $request, string $channel): JsonResponse
    {
        $user = $request->user();
        abort_unless(PortalChanged::eligible($user) && hash_equals(PortalChanged::channel($user), $channel), 403);
        $request->validate([
            'screen' => 'sometimes|in:messages,notifications,announcements,actions,action-preview,candidate-actions,candidate-preview',
            'page' => 'sometimes|integer|min:1|max:100000',
            'kind' => 'nullable|in:'.implode(',', array_keys($request->input('screen') === 'candidate-actions' ? CandidateActions::FILTERS : EmployerActions::FILTERS)),
        ]);
        $messages = $user->can('use-messages');
        $bell = PortalInbox::bell($user);
        $list = match ($request->input('screen')) {
            'candidate-actions' => view('candidate.actions.list', app(CandidateActions::class)->queue($user, $request->input('kind'), $request->integer('page', 1)))->render(),
            'candidate-preview' => $user->can(['candidate-portal', 'applications.own.view'])
                ? view('candidate.dashboard-activity', app(CandidateDashboard::class)->activity($user))->render()
                : abort(403),
            'actions' => view('employer.actions.list', app(EmployerActions::class)->queue($user, $request->input('kind'), $request->integer('page', 1)))->render(),
            'action-preview' => view('employer.actions.list', app(EmployerActions::class)->queue($user, preview: true))->render(),
            'announcements' => view('announcements.list', PortalInbox::announcements($request))->render(),
            'notifications' => view('notifications.list', PortalInbox::notifications($request))->render(),
            'messages' => $messages ? view('messages.list', PortalInbox::conversations($request))->render() : abort(403),
            default => null,
        };

        return response()->json([
            'announcementCount' => Announcement::visibleTo($user)->unreadFor($user)->count(),
            'unread' => $bell['unreadCount'],
            'recent' => view('notifications.recent', $bell)->render(),
            'threads' => $messages ? PortalInbox::unreadThreads($user) : 0,
            'list' => $list,
        ]);
    }
}
