<?php

namespace App\Enums;

use App\Models\SupportTicket;

enum SupportAction: string
{
    case Reminder = 'ticket-reminder';
    case Close = 'ticket-auto-closed';
    case Overdue = 'ticket-overdue';

    public function title(): string
    {
        return match ($this) {
            self::Reminder => 'Your support request needs a reply',
            self::Close => 'Support request closed after inactivity',
            self::Overdue => 'Support response overdue',
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Reminder => 'Our team is waiting for your reply. Open the conversation to send the information we need to continue.',
            self::Close => 'We closed this request because we didn’t hear back. You can open a new request if you still need help.',
            self::Overdue => 'The reply deadline has passed. Review this request and respond to the requester.',
        };
    }

    // A later reply, reassignment or reopening can invalidate a queued message.
    public function current(SupportTicket $ticket, int $at): bool
    {
        return match ($this) {
            self::Reminder => $ticket->status === 'waiting' && $ticket->reminded_at?->timestamp === $at,
            self::Close => $ticket->status === 'closed' && $ticket->auto_closed_at?->timestamp === $at,
            self::Overdue => $ticket->waitingForStaff() && $ticket->overdue_alerted_at?->timestamp === $at
                && $ticket->response_due_at?->lte(now()),
        };
    }
}
