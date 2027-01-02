<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\MessageReport;
use App\Models\PrivateMessage;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class MessageReportController
{
    public function index(Request $request): View
    {
        $reports = MessageReport::where('reporter_id', $request->user()->id)
            ->select(['id', 'reason', 'sent_at', 'created_at', 'resolution', 'reviewed_at'])
            ->latest('id')->paginate(15);

        return view('messages.reports', compact('reports'));
    }

    public function store(Request $request, int $contact, int $message): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', Rule::in(array_keys(MessageReport::REASONS))],
            'details' => 'nullable|required_if:reason,other|string|max:1000',
        ]);
        $viewer = $request->user();

        $created = DB::transaction(function () use ($request, $viewer, $contact, $message, $data) {
            $thread = PrivateMessage::threadsFor($viewer, $request->routeIs('messages.questions.*'))->lockForUpdate()->findOrFail($contact);
            $entry = $thread->messages()->where('recipient_id', $viewer->id)->where('sender_id', '!=', $viewer->id)
                ->lockForUpdate()->findOrFail($message);
            if ($entry->report()->exists()) {
                return false;
            }

            $report = new MessageReport;
            $report->reporter_id = $viewer->id;
            $report->sender_id = $entry->sender_id;
            $report->sent_at = $entry->created_at;
            $report->evidence = $entry->body;
            $report->reason = $data['reason'];
            $report->details = $data['details'] ?? null;
            $entry->report()->save($report);

            NoticeCenter::admins(NoticeTopic::MessageReports, 'Message reported', 'A new report is ready for review.',
                'admin.message-reports.index', ['report' => $report->id], [$viewer->id, $entry->sender_id], 'message-report-'.$report->id);

            return true;
        });

        return response()->json(['message' => $created ? 'Message reported. Track the review in My reports.' : 'You already reported this message.'], $created ? 201 : 200);
    }
}
