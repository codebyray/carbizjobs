<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SupportRecord;
use App\Models\AdminAuditEvent;
use App\Models\SupportTicket;
use App\Services\TicketDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SupportAdminController
{
    public function search(Request $request, SupportRecord $type): JsonResponse
    {
        abort_unless($type->allowed($request->user()), 403);
        $term = $request->validate(['q' => 'required|string|max:100'])['q'];
        $query = $type->query();
        if (preg_match('/^#?([1-9][0-9]{0,17})$/D', $term, $match)) {
            $query->whereKey($match[1]);
        } else {
            $field = match ($type) {
                SupportRecord::Job => 'title', SupportRecord::Report => 'reason', default => 'name',
            };
            $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("$field LIKE ? ESCAPE '!'", [$like]);
            if ($type === SupportRecord::Account) {
                $query->orWhere('email', $term);
            }
        }

        return response()->json($query->latest('id')->limit(10)->get()->map(fn ($record) => [
            'id' => $record->id, 'label' => $type->label($record),
        ]));
    }

    public function link(Request $request, SupportTicket $ticket, SupportRecord $type): RedirectResponse
    {
        abort_unless($type->allowed($request->user()), 403);
        $request->session()->setPreviousUrl(route('admin.support.show', $ticket));
        $data = $request->validate(['revision' => 'required|integer|min:1', 'record' => 'present|nullable|integer|min:1']);
        DB::transaction(function () use ($request, $ticket, $type, $data) {
            $current = SupportTicket::whereNotNull('verified_at')->lockForUpdate()->findOrFail($ticket->id);
            if ($current->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This request changed. Reload before linking records.']);
            }
            abort_if((in_array($current->category, ['dispute', 'impersonation'], true) && $type === SupportRecord::Company)
                || (in_array($current->category, ['appeal', 'messaging_appeal'], true) && $type === SupportRecord::Account && $current->related_user_id), 403);
            $field = $type->column();
            $previous = $current->$field;
            $current->$field = $data['record'] ? $type->query()->findOrFail($data['record'])->id : null;
            if (! $current->isDirty($field)) {
                return;
            }
            $current->revision++;
            $current->saveOrFail();
            $event = AdminAuditEvent::begin($request->user(), $current, 'ticket-link-'.$type->value);
            $event->compare([$field => $previous], [$field => $current->$field]);
            $event->finish('completed');
        });

        return to_route('admin.support.show', $ticket)->with('notice', $data['record'] ? 'Record linked.' : 'Link removed.');
    }

    public function bulk(Request $request, TicketDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'tickets' => 'required|array|min:1|max:15',
            'tickets.*' => ['required', 'distinct', 'regex:/^[1-9][0-9]{0,17}:[1-9][0-9]{0,9}$/D'],
            'assignee' => ['nullable', 'required_without:priority', 'integer', 'min:0'],
            'priority' => ['nullable', 'required_without:assignee', Rule::in(array_keys(SupportTicket::PRIORITIES))],
        ]);
        $versions = collect($data['tickets'])->mapWithKeys(function (string $selection) {
            [$id, $version] = explode(':', $selection);

            return [$id => $version];
        });

        DB::transaction(function () use ($versions, $request, $desk, $data) {
            $tickets = SupportTicket::whereNotNull('verified_at')->whereKey($versions->keys()->all())
                ->orderBy('id')->lockForUpdate()->get();
            if ($tickets->count() !== count($data['tickets'])) {
                throw ValidationException::withMessages(['tickets' => 'Reload the queue and check your selection.']);
            }
            foreach ($tickets as $ticket) {
                $desk->manage($ticket, $request->user(), [
                    'revision' => $versions[$ticket->id],
                    'assigned_to' => $data['assignee'] ?? $ticket->assigned_to,
                    'priority' => $data['priority'] ?? $ticket->priority,
                    'category' => $ticket->category,
                    'status' => $ticket->status,
                ]);
            }
        });

        return back()->with('notice', 'Queue changes saved.');
    }
}
