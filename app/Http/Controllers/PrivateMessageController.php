<?php

namespace App\Http\Controllers;

use App\Actions\SendPrivateMessage;
use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\ContactRequest;
use App\Models\EmployerQuestion;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\PortalInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PrivateMessageController
{
    public function index(Request $request): View
    {
        return view('messages.index', PortalInbox::conversations($request));
    }

    public function show(Request $request, int $contact): View|JsonResponse
    {
        $viewer = $request->user();
        $thread = PrivateMessage::threadsFor($viewer, $request->routeIs('messages.questions.*'))->findOrFail($contact);
        $employer = $thread->isEmployer($viewer);
        $question = $thread instanceof EmployerQuestion;
        $identity = ['company.ownerIdentity', 'company.currentVerification'];
        if (! $question) {
            $identity['recruiter'] = fn ($q) => $q->forRecipient($viewer->id);
        }

        if ($request->expectsJson()) {
            if ($request->hasHeader('X-Portal-Channel')) {
                abort_unless(hash_equals(PortalChanged::channel($viewer), $request->header('X-Portal-Channel')), 403);
            }
            $after = $request->validate(['after' => 'required|integer|min:0'])['after'];
            $entries = $thread->messages()->withExists('report')->where('id', '>', $after)->orderBy('id')->limit(30)->get();

            if (! $employer) {
                $thread->load($identity);
            }

            return response()->json([
                'identity' => $employer ? null : view('messages.identity', compact('thread'))->render(),
                'html' => view('messages.entries', compact('entries', 'viewer', 'employer'))->render(),
                'last' => $entries->last()?->id ?? (int) $after,
                'more' => $entries->count() === 30,
                'question_status' => $question ? $thread->statusLabel() : null,
                'archived' => (bool) $thread->{$thread->archiveColumn($viewer)},
            ]);
        }

        $thread->load(['company' => fn ($q) => $q->withExists('publicOpenings'), 'job']);
        if (! $question) {
            $thread->load('profile:id,user_id,handle,display_name');
        }
        if (! $employer) {
            $thread->loadMissing($identity);
        }
        $page = $thread->messages()->withExists('report')->latest('id')->cursorPaginate(30);
        $entries = $page->getCollection()->reverse();

        return view('messages.show', compact('thread', 'viewer', 'employer', 'page', 'entries', 'question'));
    }

    public function store(Request $request, int $contact): JsonResponse|RedirectResponse
    {
        $viewer = $request->user();
        $data = $request->validate([
            'body' => SendPrivateMessage::BODY,
            'client_id' => ['required', 'uuid'],
        ], ['body.regex' => 'Enter a message before sending.']);

        DB::transaction(function () use ($request, $contact, $viewer, $data) {
            $viewer = User::lockForUpdate()->findOrFail($viewer->id);
            $thread = PrivateMessage::threadsFor($viewer, $request->routeIs('messages.questions.*'))->lockForUpdate()->findOrFail($contact);
            $this->authorizeChanges($thread, $viewer);
            SendPrivateMessage::handle($thread, $viewer, $data);
        });

        return $request->expectsJson() ? response()->json(['message' => 'Message sent.', 'next' => Str::uuid()], 201)
            : to_route($request->routeIs('messages.questions.*') ? 'messages.questions.show' : 'messages.show', $contact)->with('notice', 'Message sent.');
    }

    public function read(Request $request, int $contact): JsonResponse
    {
        $viewer = $request->user();
        $through = $request->validate(['through' => 'required|integer|min:1'])['through'];
        DB::transaction(function () use ($request, $viewer, $contact, $through) {
            $thread = PrivateMessage::threadsFor($viewer, $request->routeIs('messages.questions.*'))->lockForUpdate()->findOrFail($contact);
            $thread->messages()->findOrFail($through);
            $changed = $thread->messages()->unreadBy($viewer)->where('id', '<=', $through)->update(['read_at' => now()]);
            $marked = $viewer->notifications()->where('topic', NoticeTopic::Messages->value)
                ->where($thread instanceof EmployerQuestion ? 'data->parameters->question' : 'data->parameters->contact', $thread->id)->where('data->context->message_id', '<=', (int) $through)
                ->whereNull('read_at')->update(['read_at' => now()]);
            if ($changed || $marked) {
                PortalChanged::notify($viewer);
            }
        });

        return response()->json(['read' => true]);
    }

    public function update(Request $request, int $contact): RedirectResponse
    {
        $viewer = $request->user();
        $action = $request->validate(['action' => 'required|in:archive,restore,end'])['action'];
        DB::transaction(function () use ($request, $contact, $viewer, $action) {
            $thread = PrivateMessage::threadsFor($viewer, $request->routeIs('messages.questions.*'))->lockForUpdate()->findOrFail($contact);
            if ($action === 'end') {
                $this->authorizeChanges($thread, $viewer);
                if ($thread instanceof EmployerQuestion) {
                    $thread->closed_at = now();
                } else {
                    $thread->status = 'closed';
                    $thread->responded_at = now();
                }
            } else {
                $thread->{$thread->archiveColumn($viewer)} = $action === 'archive';
                $thread->timestamps = false;
            }
            $thread->saveOrFail();
            $other = $action === 'end' ? $thread->otherParticipant($viewer) : null;
            PortalChanged::notify($viewer, $other);
        });

        return to_route('messages.index')->with('notice', match ($action) {
            'end' => 'Conversation ended.',
            'archive' => 'Conversation archived.',
            'restore' => 'Conversation moved to inbox.',
        });
    }

    private function authorizeChanges(ContactRequest|EmployerQuestion $thread, User $viewer): void
    {
        abort_unless($thread->isEmployer($viewer) || $viewer->can('profile.own.update'), 403);
    }
}
