<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ModerateProfile;
use App\Models\AdminAuditEvent;
use App\Models\ProfileReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProfileModerationController
{
    public function index(Request $request): View
    {
        $reasons = ProfileReport::reasons(false) + ProfileReport::PROJECT_REASONS;
        $filters = $request->validate([
            'report' => 'nullable|integer|min:1', 'reason' => ['nullable', Rule::in(array_keys($reasons))],
            'status' => 'nullable|in:open,waiting,submitted,hidden,reviewed,all',
            'type' => 'nullable|in:profile,project,photo',
        ]);
        $status = $filters['status'] ?? (isset($filters['report']) ? 'all' : ($request->boolean('reviewed') ? 'reviewed' : 'open'));
        $query = ProfileReport::reviewableBy($request->user())
            ->when($filters['report'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['reason'] ?? null, fn ($q, $reason) => $q->where('reason', $reason))
            ->when($filters['type'] ?? null, fn ($q, $type) => $type === 'photo'
                ? $q->whereIn('part', ['before_photo', 'after_photo']) : $q->where('part', $type));

        $counts = (clone $query)->selectRaw('count(*) as total, count(reviewed_at) as reviewed,
            sum(case when reviewed_at is null and hidden_at is not null then 1 else 0 end) as hidden,
            sum(case when reviewed_at is null and submitted_at is not null then 1 else 0 end) as submitted,
            sum(case when reviewed_at is null and requested_at is not null and submitted_at is null then 1 else 0 end) as waiting')->first();
        match ($status) {
            'open' => $query->whereNull('reviewed_at')->whereNull('requested_at')->oldest('id'),
            'submitted' => $query->pending()->whereNotNull('submitted_at')->oldest('submitted_at'),
            'waiting' => $query->pending()->whereNull('submitted_at')->oldest('requested_at'),
            'hidden' => $query->pending()->whereNotNull('hidden_at')->oldest('hidden_at'),
            'reviewed' => $query->whereNotNull('reviewed_at')->latest('reviewed_at'),
            'all' => $query->latest('id'),
        };
        $reports = $query->with(['profile:id,user_id,handle,visibility,revision', 'project:id,user_id,revision,visibility',
            'profile.moderation', 'project.moderation', 'activeDispute', 'events.actor:id,name'])->paginate(15)->withQueryString();

        return view('admin.profile-reports', compact('reports', 'status', 'filters', 'reasons', 'counts'));
    }

    public function inspect(Request $request, int $report): Response
    {
        $actor = $request->user();
        $case = ProfileReport::reviewableBy($actor)->whereNull('reviewed_at')->findOrFail($report);
        $item = $case->subject();
        $photos = [];
        if ($case->inspectable()) {
            $fields = $case->portfolio_project_id ? $item->photoFields() : ($item->photo ? ['photo'] : []);
            foreach ($fields as $field) {
                $photos[$field] = URL::temporarySignedRoute('admin.profile-reports.photo', now()->addMinutes(5), [
                    'report' => $case->id, 'field' => $field, 'viewer' => $actor->id, 'revision' => $item->revision,
                ]);
            }
        }
        AdminAuditEvent::begin($actor, $case, 'profile-inspected')->finish('completed');

        return response()->view('admin.profile-review', compact('case', 'item', 'photos'))->header('Cache-Control', 'private, no-store');
    }

    public function photo(Request $request, int $report, string $field): StreamedResponse
    {
        abort_unless($request->integer('viewer') === $request->user()->id, 403);
        $case = ProfileReport::reviewableBy($request->user())->findOrFail($report);
        $item = $case->subject();
        abort_unless($case->inspectable() && $item->revision === $request->integer('revision'), 404);
        if ($case->portfolio_project_id) {
            abort_unless(in_array($field, $item->photoFields(), true), 404);
            $path = $item->path($item->$field);
        } else {
            abort_unless($field === 'photo' && $item->photo, 404);
            $path = $item->photo;
        }
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, 'review.jpg', [
            'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function review(Request $request, int $report, ModerateProfile $moderate): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'sometimes|required|in:request,hide,restore,close',
            'version' => 'required_with:action|integer|min:1',
            'revision' => 'required_if:action,request,hide,restore|integer|min:1',
            'message' => 'required_if:action,request,hide|exclude_unless:action,request,hide|string|min:5|max:1000',
            'violation_confirmed' => 'sometimes|boolean|prohibited_unless:action,restore,close',
            'note' => 'required_if:violation_confirmed,1|nullable|string|max:1000',
        ]);
        $action = $data['action'] ?? 'close';
        $moderate->handle($request->user(), $report, $action, $data);

        return to_route('admin.profile-reports.index')->with('notice', match ($action) {
            'request' => 'Corrections requested.', 'hide' => 'Content hidden and corrections requested.',
            'restore' => 'Hold lifted. The candidate’s privacy settings still apply.',
            'close' => 'Report marked as reviewed.',
        });
    }
}
