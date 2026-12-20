<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Enums\SupportAction;
use App\Models\AdminAuditEvent;
use App\Models\SupportAutomationSetting;
use App\Models\SupportTicket;
use App\Notifications\GuestTicketLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final class SupportAutomation
{
    public function run(SupportAutomationSetting $settings, bool $preview = false): array
    {
        $counts = [];
        foreach (SupportAction::cases() as $action) {
            $query = $this->due($settings, $action);
            $counts[$action->value] = $preview ? $query->count() : 0;
            if ($preview) {
                continue;
            }
            $query->select('id')->eachById(function ($candidate) use ($settings, $action, &$counts) {
                DB::transaction(function () use ($candidate, $settings, $action, &$counts) {
                    // Recheck both the rule and the ticket after acquiring locks.
                    $current = SupportAutomationSetting::sharedLock()->findOrFail($settings->id);
                    if ($current->revision !== $settings->revision) {
                        return;
                    }
                    $ticket = $this->due($current, $action)->lockForUpdate()->find($candidate->id);
                    if ($ticket) {
                        $this->process($ticket, $action);
                        $counts[$action->value]++;
                    }
                });
            }, 100);
        }

        return $counts;
    }

    private function due(SupportAutomationSetting $settings, SupportAction $action): Builder
    {
        $query = SupportTicket::whereNotNull('verified_at');
        $enabled = match ($action) {
            SupportAction::Reminder => $settings->reminders,
            SupportAction::Close => $settings->auto_close,
            SupportAction::Overdue => $settings->overdue_alerts,
        };
        if (! $enabled) {
            return $query->whereRaw('1 = 0');
        }

        return match ($action) {
            SupportAction::Reminder => $query->where('status', 'waiting')->whereNull('reminded_at')
                ->where('waiting_since', '<=', now()->subDays($settings->reminder_days)),
            SupportAction::Close => $query->whereNotIn('category', array_keys(SupportTicket::SAFETY))->where('status', 'waiting')->where('waiting_since', '<=', now()->subDays($settings->close_days))
                // If scheduling fell behind, allow a full day after the reminder.
                ->when($settings->reminders, fn ($q) => $q->where('reminded_at', '<=', now()->subDay())),
            SupportAction::Overdue => $query->whereIn('status', ['open', 'in_progress'])
                ->whereNull('overdue_alerted_at')->where('response_due_at', '<=', now()),
        };
    }

    private function process(SupportTicket $ticket, SupportAction $action): void
    {
        $now = now();
        $event = AdminAuditEvent::begin(null, $ticket, $action->value);
        if ($action === SupportAction::Close) {
            $event->compare(['status' => 'waiting'], ['status' => 'closed']);
            $ticket->status = 'closed';
            $ticket->resolved_at = $ticket->auto_closed_at = $ticket->last_activity_at = $now;
            $ticket->revision++;
            $ticket->updateDeadline();
        } elseif ($action === SupportAction::Reminder) {
            $ticket->reminded_at = $now;
        } else {
            $ticket->overdue_alerted_at = $now;
        }
        $ticket->saveOrFail();
        $context = ['support_action' => $action->value, 'at' => $now->timestamp];
        $message = $ticket->number().' · '.$action->message();
        $notified = false;
        if ($action === SupportAction::Overdue) {
            $assigned = $ticket->assignee;
            $agents = $assigned && NoticeTopic::SupportQueue->allowed($assigned) ? [$assigned] : SupportTicket::agents()->get();
            foreach ($agents as $agent) {
                $notified = NoticeCenter::send($agent, NoticeTopic::SupportQueue, $action->title(), $message,
                    'admin.support.show', [$ticket->reference], context: $context) || $notified;
            }
        } elseif ($ticket->guest()) {
            Notification::route('mail', $ticket->guest_email)->notify(new GuestTicketLink($ticket, $action, $now->timestamp));
            $notified = true;
        } else {
            $notified = NoticeCenter::send($ticket->requester, NoticeTopic::Support, $action->title(), $message,
                'support.show', [$ticket->reference], context: $context);
        }
        $event->finish($notified || $action === SupportAction::Close ? 'completed' : 'skipped');
    }
}
