<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\SupportReply;
use App\Models\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SupportReplyController
{
    public function index(): View
    {
        return view('support.replies', [
            'replies' => SupportReply::orderByDesc('active')->orderBy('title')->get(),
        ]);
    }

    public function save(Request $request, ?SupportReply $reply = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100', Rule::unique('support_replies')->ignore($reply?->id)],
            'category' => ['nullable', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'body' => 'required|string|max:6000',
            'revision' => $reply ? 'required|integer|min:1' : 'prohibited',
        ]);
        DB::transaction(function () use ($request, $reply, $data) {
            $model = $reply ? $this->lock($reply, $data['revision']) : new SupportReply;
            $model->title = $data['title'];
            $model->category = $data['category'] ?? null;
            $model->body = $data['body'];
            $model->saveOrFail();
            AdminAuditEvent::begin($request->user(), $model, $reply ? 'reply-edited' : 'reply-created')->finish('completed');
        });

        return to_route('admin.support.replies')->with('notice', $reply ? 'Saved reply updated.' : 'Saved reply created.');
    }

    public function availability(Request $request, SupportReply $reply): RedirectResponse
    {
        $data = $request->validate(['active' => 'required|boolean', 'revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $reply, $data) {
            $model = $this->lock($reply, $data['revision']);
            $model->active = $data['active'];
            $model->saveOrFail();
            AdminAuditEvent::begin($request->user(), $model, $model->active ? 'reply-restored' : 'reply-archived')->finish('completed');
        });

        return to_route('admin.support.replies')->with('notice', $data['active'] ? 'Saved reply restored.' : 'Saved reply archived.');
    }

    private function lock(SupportReply $reply, int $revision): SupportReply
    {
        $current = SupportReply::lockForUpdate()->findOrFail($reply->id);
        if ($current->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'This saved reply changed. Reload before editing.']);
        }
        $current->revision++;

        return $current;
    }
}
