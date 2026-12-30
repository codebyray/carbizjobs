<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\FeatureIdea;
use App\Models\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FeatureIdeaController
{
    public function index(Request $request): View
    {
        $staff = $request->routeIs('admin.support.features');
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'stage' => ['nullable', Rule::in(array_keys(FeatureIdea::STAGES))],
            'sort' => 'nullable|in:popular,newest',
        ] + ($staff ? ['visibility' => 'nullable|in:public,hidden'] : []));
        $ideas = FeatureIdea::query()->withCount('voters');
        if ($staff) {
            $ideas->withCount('tickets');
            if (isset($filters['visibility'])) {
                $ideas->where('published', $filters['visibility'] === 'public');
            }
        } else {
            $ideas->where('published', true);
            if ($request->user()) {
                $ideas->withExists(['voters as voted' => fn ($query) => $query->whereKey($request->user()->id)]);
            }
        }

        if (filled($filters['q'] ?? null)) {
            $like = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $ideas->where(fn ($q) => $q->whereRaw("title LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("summary LIKE ? ESCAPE '!'", [$like]));
        }
        $ideas = $ideas->when($filters['stage'] ?? null, fn ($query, $stage) => $query->where('stage', $stage))
            ->when(($filters['sort'] ?? 'popular') === 'popular', fn ($q) => $q->orderByDesc('voters_count'))
            ->latest('id')->paginate(12)->withQueryString();

        return view($staff ? 'support.features' : 'feature-requests', compact('ideas', 'filters', 'staff'));
    }

    public function vote(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->status === UserStatus::Active, 403);
        $add = $request->isMethod('put');

        DB::transaction(function () use ($user, $id, $add) {
            $idea = FeatureIdea::where('published', true)->lockForUpdate()->findOrFail($id);
            if ($add) {
                if (! $idea->acceptingVotes()) {
                    throw ValidationException::withMessages(['vote' => 'Voting has closed for this request.']);
                }
                if (! $idea->voters()->whereKey($user->id)->exists()) {
                    $idea->voters()->attach($user->id);
                }
            } else {
                $idea->voters()->detach($user->id);
            }
        });

        return back()->with('notice', $add ? 'Vote recorded.' : 'Vote removed.');
    }

    public function connect(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'mode' => 'required|in:create,link,unlink',
            'idea_id' => 'required_if:mode,link|nullable|integer|min:1',
        ] + ($request->input('mode') === 'create' ? $this->fields() : []));

        DB::transaction(function () use ($request, $ticket, $data) {
            $ticket = SupportTicket::whereNotNull('verified_at')->where('feedback_type', 'idea')
                ->lockForUpdate()->findOrFail($ticket->id);
            $this->checkRevision($ticket->revision, $data);
            $idea = match ($data['mode']) {
                'create' => $this->saveIdea($request, new FeatureIdea, $data),
                'link' => FeatureIdea::findOrFail($data['idea_id']),
                'unlink' => null,
            };
            $before = $ticket->feature_idea_id;
            if ($before === $idea?->id) {
                return;
            }
            $ticket->feature_idea_id = $idea?->id;
            $ticket->revision++;
            $ticket->saveOrFail();
            $event = AdminAuditEvent::begin($request->user(), $ticket, 'ticket-feature');
            $event->compare(['feature_id' => $before], ['feature_id' => $ticket->feature_idea_id]);
            $event->finish('completed');
        });

        return to_route('admin.support.show', $ticket)->with('notice', $data['mode'] === 'unlink'
            ? 'Feature request unlinked.' : 'Feature request linked.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate($this->fields() + ['revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $id, $data) {
            $idea = FeatureIdea::lockForUpdate()->findOrFail($id);
            $this->checkRevision($idea->revision, $data);
            $this->saveIdea($request, $idea, $data);
        });

        return back()->with('notice', 'Feature request saved.');
    }

    private function fields(): array
    {
        return [
            'title' => 'required|string|max:120',
            'summary' => 'required|string|max:800',
            'stage' => ['required', Rule::in(array_keys(FeatureIdea::STAGES))],
            'published' => 'required|boolean',
        ];
    }

    private function saveIdea(Request $request, FeatureIdea $idea, array $data): FeatureIdea
    {
        $new = ! $idea->exists;
        $before = $idea->only('published', 'stage');
        $idea->title = $data['title'];
        $idea->summary = $data['summary'];
        $idea->stage = $data['stage'];
        $idea->published = (bool) $data['published'];
        $idea->revision = $new ? 1 : $idea->revision + 1;
        $idea->saveOrFail();
        $event = AdminAuditEvent::begin($request->user(), $idea, $new ? 'feature-created' : 'feature-updated');
        $event->compare($before, $idea->only('published', 'stage'));
        $event->finish('completed');

        return $idea;
    }

    private function checkRevision(int $revision, array $data): void
    {
        if ($revision !== (int) $data['revision']) {
            throw ValidationException::withMessages(['revision' => 'This record changed. Reload before saving.']);
        }
    }
}
