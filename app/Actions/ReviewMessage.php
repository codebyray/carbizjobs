<?php

namespace App\Actions;

use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\AdminAuditEvent;
use App\Models\ContactRequest;
use App\Models\EmployerQuestion;
use App\Models\MessageReport;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReviewMessage
{
    public function handle(User $actor, int $id, string $action, string $note): void
    {
        DB::transaction(function () use ($actor, $id, $action, $note) {
            abort_unless($actor->hasVerifiedEmail() && $actor->can(['admin.access', 'messages.moderate']), 403);
            $report = MessageReport::reviewableBy($actor)->lockForUpdate()->findOrFail($id);
            $restore = $action === 'restore';
            $pause = $action === 'pause';

            if ($restore ? ! $report->pausedNow() : $report->reviewed_at !== null) {
                throw ValidationException::withMessages(['action' => 'This report has changed. Review the latest decision.']);
            }
            if ($pause || $restore) {
                $sender = User::lockForUpdate()->find($report->sender_id);
                abort_unless($sender && ModerateAccount::canChangeStatus($actor, $sender), 403);
                if ($pause && $sender->messagingPauseUntil()) {
                    throw ValidationException::withMessages(['action' => 'Sending is already paused. Review the current restriction.']);
                }
            }

            if ($restore) {
                $report->lifted_at = now();
                $report->lifted_by = $actor->id;
                $report->lift_note = $note;
            } else {
                $report->resolution = $action === 'dismiss' ? 'dismissed' : 'confirmed';
                $report->reviewed_at = now();
                $report->reviewed_by = $actor->id;
                $report->review_note = $note;
                if ($pause) {
                    $report->restricted_until = now()->addDays(config('recruiting.sending_pause_days'));
                }
                if ($report->resolution === 'confirmed' && $report->private_message_id) {
                    // Never overwrite a participant's block or close a later introduction.
                    $message = PrivateMessage::find($report->private_message_id);
                    $closed = $message?->employer_question_id
                        ? EmployerQuestion::whereKey($message->employer_question_id)->whereNull('closed_at')->update(['closed_at' => now()])
                        : ContactRequest::whereKey($message?->contact_request_id)->where('status', 'accepted')
                            ->update(['status' => 'closed', 'responded_at' => now()]);
                    if ($closed) {
                        PortalChanged::notify($report->reporter, User::find($report->sender_id));
                    }
                }
            }
            $report->saveOrFail();
            $audit = match ($action) {
                'restore' => 'message-restored', 'pause' => 'message-restricted',
                'confirm' => 'message-confirmed', 'dismiss' => 'message-dismissed',
            };
            AdminAuditEvent::begin($actor, $report, $audit)->finish('completed');

            if (! $restore) {
                NoticeCenter::send($report->reporter, NoticeTopic::MessageSafety, 'Message report reviewed',
                    'The review is complete. You can check the outcome in My reports.',
                    'messages.reports.index', event: 'message-reviewed-'.$id, context: ['action' => 'reviewed', 'report' => $id]);
            }
            if ($pause || $restore) {
                NoticeCenter::send($sender, NoticeTopic::MessageSafety, $pause ? 'Sending temporarily paused' : 'Sending restored',
                    $pause ? 'Following a review, sending messages and new contact requests is paused until '.$report->restricted_until->format('M j, Y H:i T').'.' : 'You can send messages and contact requests again.',
                    'messages.index', event: 'message-'.$action.'-'.$id, context: ['action' => $action, 'report' => $id]);
            }
        });
    }
}
