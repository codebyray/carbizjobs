<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\ContactRequest;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PrivateMessageController
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $folder = $request->validate(['folder' => 'sometimes|in:inbox,unread,archived'])['folder'] ?? 'inbox';
        $unread = fn ($q) => $q->unreadBy($viewer);
        $threads = ContactRequest::conversationsFor($viewer)
            ->archivedFor($viewer, $folder === 'archived')
            ->when($folder === 'unread', fn ($q) => $q->whereHas('messages', $unread))
            ->with(['profile:id,user_id,display_name,handle', 'company', 'latestMessage'])
            ->withCount(['messages as unread_count' => $unread])
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('messages.index', compact('threads', 'folder', 'viewer'));
    }

    public function show(Request $request, int $contact): View|JsonResponse
    {
        $viewer = $request->user();
        $thread = ContactRequest::conversationsFor($viewer)->findOrFail($contact);
        $employer = $thread->sender_id === $viewer->id;

        if ($request->expectsJson()) {
            $after = $request->validate(['after' => 'required|integer|min:0'])['after'];
            $entries = $thread->messages()->withExists('report')->where('id', '>', $after)->orderBy('id')->limit(30)->get();

            return response()->json([
                'html' => view('messages.entries', compact('entries', 'viewer'))->render(),
                'last' => $entries->last()?->id ?? (int) $after,
            ]);
        }

        $thread->load(['company' => fn ($q) => $q->withExists('publicOpenings'), 'profile:id,user_id,handle,display_name', 'job']);
        $page = $thread->messages()->withExists('report')->latest('id')->cursorPaginate(30);
        $entries = $page->getCollection()->reverse();

        return view('messages.show', compact('thread', 'viewer', 'employer', 'page', 'entries'));
    }

    public function store(Request $request, int $contact): JsonResponse|RedirectResponse
    {
        $viewer = $request->user();
        $data = $request->validate([
            'body' => ['required', 'string', 'max:3000', 'regex:/[^\s\p{C}]/u'],
            'client_id' => ['required', 'uuid'],
        ], ['body.regex' => 'Enter a message before sending.']);

        DB::transaction(function () use ($contact, $viewer, $data) {
            $viewer = User::lockForUpdate()->findOrFail($viewer->id);
            $thread = ContactRequest::conversationsFor($viewer)->lockForUpdate()->findOrFail($contact);
            $this->authorizeChanges($thread, $viewer);
            if ($viewer->messagingPauseUntil()) {
                throw ValidationException::withMessages(['body' => 'Sending is temporarily paused. Check Messages for details.']);
            }
            // A retry after a lost response must not send another message or notification.
            $previous = $thread->messages()->where('sender_id', $viewer->id)->where('client_id', $data['client_id'])->first();
            if ($previous) {
                if ($previous->body !== $data['body']) {
                    throw ValidationException::withMessages(['body' => 'This form was already used. Refresh the conversation before sending again.']);
                }

                return;
            }

            $recipient = $thread->sender_id === $viewer->id ? $thread->profile->user : $thread->sender;
            $notify = ! $thread->messages()->unreadBy($recipient)->exists();
            $message = new PrivateMessage;
            $message->sender_id = $viewer->id;
            $message->recipient_id = $recipient->id;
            $message->body = $data['body'];
            $message->client_id = $data['client_id'];
            $thread->messages()->save($message);
            $thread->candidate_archived = $thread->employer_archived = false;
            $thread->updated_at = now();
            $thread->saveOrFail();

            if ($notify) {
                NoticeCenter::send($recipient, NoticeTopic::Messages, 'New private message',
                    'You have a new message. Sign in to read it and reply.',
                    'messages.show', ['contact' => $thread->id], 'message-'.$message->id, ['message_id' => $message->id]);
            }
        });

        return $request->expectsJson() ? response()->json(['message' => 'Message sent.', 'next' => Str::uuid()], 201)
            : to_route('messages.show', $contact)->with('notice', 'Message sent.');
    }

    public function read(Request $request, int $contact): JsonResponse
    {
        $viewer = $request->user();
        $through = $request->validate(['through' => 'required|integer|min:1'])['through'];
        DB::transaction(function () use ($viewer, $contact, $through) {
            $thread = ContactRequest::conversationsFor($viewer)->lockForUpdate()->findOrFail($contact);
            $thread->messages()->findOrFail($through);
            $thread->messages()->unreadBy($viewer)->where('id', '<=', $through)->update(['read_at' => now()]);
            $viewer->notifications()->where('topic', NoticeTopic::Messages->value)
                ->where('data->parameters->contact', $thread->id)->where('data->context->message_id', '<=', (int) $through)
                ->whereNull('read_at')->update(['read_at' => now()]);
        });

        return response()->json(['read' => true]);
    }

    public function update(Request $request, int $contact): RedirectResponse
    {
        $viewer = $request->user();
        $action = $request->validate(['action' => 'required|in:archive,restore,end'])['action'];
        DB::transaction(function () use ($contact, $viewer, $action) {
            $thread = ContactRequest::conversationsFor($viewer)->lockForUpdate()->findOrFail($contact);
            if ($action === 'end') {
                $this->authorizeChanges($thread, $viewer);
                $thread->status = 'closed';
                $thread->responded_at = now();
            } else {
                $thread->{$thread->archiveColumn($viewer)} = $action === 'archive';
                $thread->timestamps = false;
            }
            $thread->saveOrFail();
        });

        return to_route('messages.index')->with('notice', match ($action) {
            'end' => 'Conversation ended.',
            'archive' => 'Conversation archived.',
            'restore' => 'Conversation moved to inbox.',
        });
    }

    private function authorizeChanges(ContactRequest $thread, User $viewer): void
    {
        abort_unless($thread->sender_id === $viewer->id || $viewer->can('profile.own.update'), 403);
    }
}
