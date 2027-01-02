<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\GuestTicketLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class TicketDesk
{
    public function create(?User $requester, array $data): SupportTicket
    {
        $ticket = new SupportTicket;
        $ticket->reference = (string) Str::uuid();
        $ticket->user_id = $requester?->id;
        if ($requester) {
            $ticket->verified_at = now();
        } else {
            $ticket->guest_name = $data['name'];
            $ticket->guest_email = $data['email'];
        }
        $ticket->subject = $data['subject'];
        $ticket->feedback_type = $data['feedback_type'] ?? null;
        $ticket->category = $data['category'];
        if (in_array($ticket->category, ['dispute', 'impersonation'], true)) {
            $ticket->related_company_id = $data['company_id'];
        } elseif ($ticket->category === 'messaging_appeal') {
            $ticket->related_user_id = $requester->id;
        }
        $ticket->priority = $data['priority'];
        $ticket->last_activity_at = now();
        $ticket->updateDeadline();

        $this->write($ticket, $requester, $data, false, false);

        if ($ticket->guest()) {
            $this->sendLink($ticket);
        }

        return $ticket;
    }

    public function reply(SupportTicket $ticket, ?User $actor, array $data, bool $staff, bool $internal): void
    {
        abort_if($internal && ! $staff, 403);
        $this->write($ticket, $actor, $data, $staff, $internal);

        // A failed queue dispatch must never remove attachments from a committed reply.
        if ($staff && ! $internal && $ticket->guest()) {
            $this->sendLink($ticket);
        }
    }

    private function write(SupportTicket $ticket, ?User $actor, array $data, bool $staff, bool $internal): void
    {
        $files = [];
        try {
            foreach ($data['attachments'] ?? [] as $file) {
                $path = $file->store('support/'.$ticket->reference, 'local');
                throw_unless($path, new \RuntimeException('Unable to store support attachment.'));
                $files[] = [
                    'path' => $path, 'name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(), 'size' => $file->getSize(),
                ];
            }

            DB::transaction(function () use ($ticket, $actor, $data, $staff, $internal, $files) {
                $new = ! $ticket->exists;
                if ($new) {
                    $ticket->saveOrFail();
                } else {
                    $ticket = SupportTicket::whereNotNull('verified_at')->lockForUpdate()->findOrFail($ticket->id);
                    if (! $internal && $ticket->status === 'closed') {
                        throw ValidationException::withMessages(['body' => 'This request has been closed. Start a new request for further help.']);
                    }
                }

                $decision = $data['decision'] ?? null;
                if ($decision) {
                    abort_unless(! $new && $staff && ! $internal && isset($ticket->decisions($actor)[$decision]), 403);
                    if ($ticket->revision !== (int) $data['revision'] || $ticket->status === 'resolved') {
                        throw ValidationException::withMessages(['decision' => 'Review the latest conversation before sending a decision.']);
                    }
                }
                $message = new SupportMessage;
                $message->decision = $decision;
                $message->user_id = $actor?->id;
                $message->body = $data['body'];
                $message->staff = $staff;
                $message->internal = $internal;
                $message->attachments = $files;
                $ticket->messages()->save($message);

                if ($internal) {
                    AdminAuditEvent::begin($actor, $ticket, 'ticket-note')->finish('completed');

                    return;
                }

                if (! $new) {
                    $ticket->status = $decision ? 'resolved' : ($staff ? 'waiting' : 'open');
                    if ($staff) {
                        $ticket->first_response_at ??= now();
                    }
                    $ticket->startTurn();
                    $ticket->resolved_at = $decision ? now() : null;
                    $ticket->last_activity_at = now();
                    $ticket->updateDeadline();
                    $ticket->revision++;
                    $ticket->saveOrFail();
                }

                if ($staff) {
                    AdminAuditEvent::begin($actor, $ticket, $decision ? 'ticket-decision' : 'ticket-reply')->finish('completed');
                    if (! $ticket->guest()) {
                        $this->notifyRequester($ticket, $decision ? 'A review decision is available.' : 'Support replied to your request.');
                    }
                } elseif ($ticket->verified_at) {
                    $this->notifyTeam($ticket, $new);
                    if ($new) {
                        NoticeCenter::send($actor, NoticeTopic::Support, 'Support request received',
                            $ticket->number().' is in our support queue.', 'support.show', [$ticket->reference]);
                    }
                }
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete(array_column($files, 'path'));
            throw $error;
        }
    }

    public function confirmGuest(SupportTicket $ticket, int $version): bool
    {
        return DB::transaction(function () use ($ticket, $version) {
            $ticket = SupportTicket::lockForUpdate()->findOrFail($ticket->id);
            if (! $ticket->guest() || $ticket->access_version !== $version) {
                return false;
            }
            if (! $ticket->verified_at) {
                $ticket->verified_at = $ticket->last_activity_at = now();
                if ($ticket->category === 'appeal') {
                    $ticket->related_user_id = User::where('email', $ticket->guest_email)->whereIn('status', ['suspended', 'banned'])->value('id');
                }
                $ticket->updateDeadline();
                $this->notifyTeam($ticket, true);
            }
            $ticket->access_version++;
            $ticket->saveOrFail();

            return true;
        });
    }

    public function manage(SupportTicket $ticket, User $actor, array $data): void
    {
        DB::transaction(function () use ($ticket, $actor, $data) {
            $ticket = SupportTicket::whereNotNull('verified_at')->lockForUpdate()->findOrFail($ticket->id);
            if ($ticket->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This request changed. Reload before saving.']);
            }
            $assigned = $data['assigned_to'] ? SupportTicket::agents()->find($data['assigned_to']) : null;
            if ($data['assigned_to'] && ! $assigned) {
                throw ValidationException::withMessages(['assigned_to' => 'Choose an active support team member.']);
            }

            if ($ticket->category !== $data['category'] && (isset(SupportTicket::SAFETY[$ticket->category]) || isset(SupportTicket::SAFETY[$data['category']]))) {
                throw ValidationException::withMessages(['category' => 'Safety reviews keep their original category.']);
            }
            if (isset(SupportTicket::SAFETY[$ticket->category]) && ! in_array($ticket->status, ['resolved', 'closed'], true)
                && in_array($data['status'], ['resolved', 'closed'], true)) {
                throw ValidationException::withMessages(['status' => 'Send a review decision before closing this case.']);
            }

            $fields = ['assigned_to', 'status', 'priority', 'category'];
            $before = $ticket->only($fields);
            $wasWaiting = $ticket->waitingForStaff();
            $ticket->assigned_to = $assigned?->id;
            $ticket->status = $data['status'];
            $ticket->priority = $data['priority'];
            $ticket->category = $data['category'];
            if (! $ticket->isDirty($fields)) {
                return;
            }

            if ($ticket->isDirty('status')) {
                if (! $wasWaiting || ! $ticket->waitingForStaff()) {
                    $ticket->startTurn();
                }
                if (! $wasWaiting && $ticket->waitingForStaff()) {
                    $ticket->last_activity_at = now();
                }
                $ticket->resolved_at = in_array($ticket->status, ['resolved', 'closed'], true) ? now() : null;
            }
            $ticket->updateDeadline();
            if ($ticket->isDirty(['assigned_to', 'response_due_at'])) {
                $ticket->overdue_alerted_at = null;
            }
            $ticket->revision++;
            $ticket->saveOrFail();
            $event = AdminAuditEvent::begin($actor, $ticket, 'ticket-updated');
            $event->compare($before, $ticket->only($fields));
            $event->finish('completed');

            if ($ticket->wasChanged('assigned_to') && $assigned && ! $assigned->is($actor)) {
                NoticeCenter::send($assigned, NoticeTopic::SupportQueue, 'Support request assigned',
                    $ticket->number().' was assigned to you.', 'admin.support.show', [$ticket->reference]);
            }
            if ($ticket->wasChanged('status')) {
                $this->notifyRequester($ticket, 'Status changed to '.SupportTicket::STATUSES[$ticket->status].'.');
            }
        });
    }

    public function sendLink(SupportTicket $ticket): void
    {
        Notification::route('mail', $ticket->guest_email)->notify(new GuestTicketLink($ticket));
    }

    private function notifyRequester(SupportTicket $ticket, string $message): void
    {
        if ($ticket->guest()) {
            $this->sendLink($ticket);
        } else {
            NoticeCenter::send($ticket->requester, NoticeTopic::Support, 'Support request updated',
                $ticket->number().' · '.$message, 'support.show', [$ticket->reference]);
        }
    }

    private function notifyTeam(SupportTicket $ticket, bool $new): void
    {
        $title = $new ? 'New support request' : 'New requester reply';
        $message = $ticket->number().' · '.SupportTicket::CATEGORIES[$ticket->category];
        if ($ticket->assignee && NoticeTopic::SupportQueue->allowed($ticket->assignee)) {
            NoticeCenter::send($ticket->assignee, NoticeTopic::SupportQueue, $title, $message, 'admin.support.show', [$ticket->reference]);
        } else {
            NoticeCenter::admins(NoticeTopic::SupportQueue, $title, $message, 'admin.support.show', [$ticket->reference]);
        }
    }
}
