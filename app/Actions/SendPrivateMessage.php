<?php

namespace App\Actions;

use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\ContactRequest;
use App\Models\EmployerQuestion;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Validation\ValidationException;

final class SendPrivateMessage
{
    public const BODY = ['required', 'string', 'max:3000', 'regex:/[^\s\p{C}]/u'];

    // The caller holds the thread and sender locks, including for the first question.
    public static function handle(ContactRequest|EmployerQuestion $thread, User $viewer, array $data): void
    {
        $question = $thread instanceof EmployerQuestion;
        $recipient = $thread->otherParticipant($viewer);
        if ($viewer->messagingPauseUntil() || ($question && $recipient->messagingPauseUntil())) {
            throw ValidationException::withMessages(['body' => 'Sending is temporarily paused. Check Messages for details.']);
        }

        $previous = $thread->messages()->where('sender_id', $viewer->id)->where('client_id', $data['client_id'])->first();
        if ($previous) {
            if ($previous->body !== $data['body']) {
                throw ValidationException::withMessages(['body' => 'This form was already used. Refresh the conversation before sending again.']);
            }

            return;
        }

        $notify = ! $thread->messages()->unreadBy($recipient)->exists();
        $message = new PrivateMessage;
        $message->sender_id = $viewer->id;
        $message->recipient_id = $recipient->id;
        $message->body = $data['body'];
        $message->client_id = $data['client_id'];
        $thread->messages()->save($message);
        $thread->candidate_archived = $thread->employer_archived = false;
        if ($question) {
            $thread->answered_at = $thread->isEmployer($viewer) ? now() : null;
            $thread->first_answered_at ??= $thread->answered_at;
        }
        $thread->updated_at = now();
        $thread->saveOrFail();

        PortalChanged::notify($viewer, $recipient);
        if ($notify) {
            $title = $question ? ($thread->isEmployer($viewer) ? 'Employer replied to your question' : 'New candidate question') : 'New private message';
            NoticeCenter::send($recipient, NoticeTopic::Messages, $title,
                'You have a new message. Sign in to read it and reply.',
                $question ? 'messages.questions.show' : 'messages.show', [$question ? 'question' : 'contact' => $thread->id],
                'message-'.$message->id, ['message_id' => $message->id]);
        }
    }
}
