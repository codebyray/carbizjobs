<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\Announcement;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AnnouncementController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(array_keys(Announcement::STATUSES))],
            'audience' => ['nullable', 'string', Rule::in(array_keys(Announcement::AUDIENCES))],
            'q' => 'nullable|string|max:100',
        ]);

        $announcements = Announcement::query()->withCount('readers')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->inStatus($status))
            ->when($filters['audience'] ?? null, fn ($q, $audience) => $q->where('audience', $audience))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('title', 'like', '%'.$term.'%'))
            ->latest('updated_at')->latest('id')->paginate(15)->withQueryString();

        return view('admin.announcements.index', compact('announcements', 'filters'));
    }

    public function create(): View
    {
        return view('admin.announcements.form', ['announcement' => new Announcement]);
    }

    public function edit(Announcement $announcement): View
    {
        return view('admin.announcements.form', compact('announcement'));
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $endRules = ['nullable', 'date_format:Y-m-d\TH:i'];
        if ($request->filled('starts_at')) {
            $endRules[] = 'after:starts_at';
        }
        if ($request->boolean('enabled')) {
            $endRules[] = 'after:now';
        }
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'body' => 'required|string|max:4000',
            'audience' => ['required', 'string', Rule::in(array_keys(Announcement::AUDIENCES))],
            'severity' => ['required', 'string', Rule::in(array_keys(Announcement::SEVERITIES))],
            'enabled' => 'required|boolean',
            'starts_at' => 'nullable|date_format:Y-m-d\TH:i',
            'ends_at' => $endRules,
        ], ['ends_at.after' => 'Choose an end time after the start time. Published announcements must end in the future.']);

        $announcement = DB::transaction(function () use ($request, $id, $data) {
            $record = $id === null ? new Announcement : $this->lock($request, $id);
            $before = $record->getAttributes();
            $record->forceFill($data + ['starts_at' => null, 'ends_at' => null]);
            if ($id === null) {
                $record->created_by = $request->user()->id;
                $record->revision = 1;
            } elseif ($record->isClean()) {
                return $record;
            } else {
                $record->revision++;
                if ($record->isDirty(['title', 'body', 'severity', 'audience'])) {
                    $record->readers()->detach();
                }
            }

            $record->saveOrFail();
            $event = AdminAuditEvent::begin($request->user(), $record, $id === null ? 'announcement-create' : 'announcement-update');
            $fields = ['title', 'severity', 'audience', 'starts_at', 'ends_at', 'enabled', 'revision'];
            $event->compare(Arr::only($before, $fields), Arr::only($record->getAttributes(), $fields));
            $event->finish('completed');

            return $record;
        });

        return to_route('admin.announcements.index')->with('notice', match ($announcement->status()) {
            'inactive' => 'Announcement saved as unpublished.',
            'scheduled' => 'Announcement scheduled.',
            'live' => 'Announcement published.',
            'expired' => 'Announcement saved. Its end time has passed.',
        });
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $record = $this->lock($request, $id);
            $event = AdminAuditEvent::begin($request->user(), $record, 'announcement-delete');
            $event->compare($record->only('title', 'audience', 'severity'), []);
            $record->delete();
            $event->finish('completed');
        });

        return to_route('admin.announcements.index')->with('notice', 'Announcement deleted.');
    }

    private function lock(Request $request, int $id): Announcement
    {
        $request->validate(['revision' => 'required|integer|min:1']);
        $record = Announcement::lockForUpdate()->findOrFail($id);
        if ($record->revision !== $request->integer('revision')) {
            throw ValidationException::withMessages(['revision' => 'Another administrator changed this announcement. Reload before continuing.']);
        }

        return $record;
    }
}
