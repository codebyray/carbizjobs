<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ModerateAccount;
use App\Actions\ReviewMessage;
use App\Models\AdminAuditEvent;
use App\Models\MessageReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class MessageReviewController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'report' => 'nullable|integer|min:1',
            'sender' => 'nullable|integer|min:1',
            'status' => 'nullable|in:open,confirmed,dismissed,paused,all',
            'reason' => ['nullable', 'string', Rule::in(array_keys(MessageReport::REASONS))],
        ]);
        $actor = $request->user();
        $status = $filters['status'] ?? (isset($filters['report']) ? 'all' : 'open');
        $query = MessageReport::reviewableBy($actor)
            ->select(['id', 'reason', 'sender_id', 'created_at', 'reviewed_at', 'resolution', 'restricted_until', 'lifted_at'])
            ->when($filters['report'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['sender'] ?? null, fn ($q, $id) => $q->where('sender_id', $id))
            ->when($filters['reason'] ?? null, fn ($q, $reason) => $q->where('reason', $reason));
        match ($status) {
            'paused' => $query->paused(),
            'all' => $query,
            'open' => $query->whereNull('reviewed_at')->oldest('id'),
            default => $query->where('resolution', $status),
        };
        $reports = $query->when($status !== 'open', fn ($q) => $q->latest('id'))->paginate(15)->withQueryString();
        $history = MessageReport::reviewableBy($actor)->whereIn('sender_id', $reports->pluck('sender_id'))
            ->where('resolution', 'confirmed')->selectRaw('sender_id, count(*) as total')->groupBy('sender_id')->pluck('total', 'sender_id');

        return view('admin.message-reports.index', compact('reports', 'filters', 'status', 'history'));
    }

    public function inspect(Request $request, int $report): View
    {
        $actor = $request->user();
        $case = MessageReport::reviewableBy($actor)->with(['reviewer:id,name', 'liftedBy:id,name', 'sender'])->findOrFail($report);
        AdminAuditEvent::begin($actor, $case, 'message-inspected')->finish('completed');
        $canRestrict = $case->sender && ModerateAccount::canChangeStatus($actor, $case->sender);
        $paused = $case->sender?->messagingPauseUntil();

        return view('admin.message-reports.review', compact('case', 'canRestrict', 'paused'));
    }

    public function resolve(Request $request, int $report, ReviewMessage $review): RedirectResponse
    {
        $values = $request->validate([
            'action' => 'required|in:dismiss,confirm,pause,restore',
            'note' => 'required|string|min:5|max:1000',
        ]);

        $review->handle($request->user(), $report, $values['action'], $values['note']);

        return back()->with('notice', match ($values['action']) {
            'restore' => 'Sending restored. Closed conversations stay closed.',
            'pause' => 'Report confirmed and sending paused.',
            'confirm' => 'Report confirmed. The conversation is closed.',
            'dismiss' => 'Report dismissed.',
        });
    }
}
