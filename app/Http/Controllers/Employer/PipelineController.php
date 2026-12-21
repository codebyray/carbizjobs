<?php

namespace App\Http\Controllers\Employer;

use App\Enums\EmployerStatus;
use App\Enums\HiringStage;
use App\Models\ContactRequest;
use App\Models\Interview;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PipelineController
{
    private const LANE_LIMIT = 10;

    private const RELATIONS = [
        'company:id,name', 'listing:id,title,status,expires_at,city,state_code,employer_id',
        'profile:id,display_name,headline,handle,city,state_code,photo',
    ];

    public function index(Request $request): View|JsonResponse|RedirectResponse
    {
        $viewer = $request->user();
        $data = $request->validate([
            'view' => 'nullable|in:board,list',
            'q' => 'nullable|string|max:100',
            'company' => 'nullable|integer|min:1',
            'listing' => 'nullable|integer|min:1',
            'stage' => ['nullable', Rule::enum(HiringStage::class)],
            'follow' => 'nullable|in:scheduled,due,overdue',
            'entry' => 'nullable|integer|min:1',
            'candidate' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1|max:100000',
        ]);
        $filters = array_filter(Arr::except($data, ['page', 'candidate', 'entry']), fn ($value) => filled($value));
        $board = ($filters['view'] ?? 'board') === 'board';
        $companies = $viewer->employers()->where('status', EmployerStatus::Active)->orderBy('name')->get(['id', 'name']);
        $jobs = $viewer->jobListings()->whereIn('employer_id', $companies->modelKeys())
            ->orderBy('title')->get(['job_listings.id', 'employer_id', 'title', 'job_listings.city', 'job_listings.state_code']);
        abort_if(isset($filters['company']) && ! $companies->contains((int) $filters['company']), 404);
        if (isset($filters['listing'])) {
            $job = $jobs->find((int) $filters['listing']);
            abort_if(! $job || (isset($filters['company']) && $job->employer_id !== (int) $filters['company']), 404);
        }

        $today = now(PipelineEntry::TIMEZONE)->toDateString();
        $query = PipelineEntry::accessibleTo($viewer)
            ->when($filters['follow'] ?? null, function ($q, $filter) use ($today) {
                $q->whereNotNull('follow_up_on')->orderBy('follow_up_on');
                if ($filter !== 'scheduled') {
                    $q->whereDate('follow_up_on', $filter === 'due' ? '<=' : '<', $today);
                }
            })
            ->when($filters['company'] ?? null, fn ($q, $id) => $q->where('employer_id', $id))
            ->when($filters['listing'] ?? null, fn ($q, $id) => $q->where('job_listing_id', $id))
            ->when($filters['stage'] ?? null, fn ($q, $stage) => $q->where('stage', $stage))
            ->when(isset($filters['q']), fn ($q) => $q->whereHas('profile', fn ($profile) => $profile->matching($filters['q'])));
        $stages = isset($filters['stage']) ? [HiringStage::from($filters['stage'])] : HiringStage::cases();
        $counts = (clone $query)->reorder()->groupBy('stage')->selectRaw('stage, count(*) as total')->toBase()->pluck('total', 'stage');
        $query->withCount(['activities as notes_count' => fn ($q) => $q->whereNotNull('note')])->latest('updated_at')->latest('id');

        $query->addSelect([
            'interview_id' => Interview::visibleTo($viewer)->select('id')->whereColumn('pipeline_entry_id', 'pipeline_entries.id')
                ->where('active_until', '>', now())->limit(1),
            'connection_id' => ContactRequest::conversationsFor($viewer)->select('id')->where('sender_id', $viewer->id)
                ->whereColumn('candidate_profile_id', 'pipeline_entries.candidate_profile_id')
                ->whereColumn('employer_id', 'pipeline_entries.employer_id')->limit(1),
        ]);

        if ($board) {
            // Bound each lane independently, so one busy stage cannot hide all other stages.
            $entries = new Collection;
            foreach ($stages as $stage) {
                if ($counts->get($stage->value)) {
                    $entries = $entries->merge((clone $query)->where('stage', $stage)->limit(self::LANE_LIMIT)->get());
                }
            }
            $entries->load(self::RELATIONS);
        } else {
            $entries = $query->with(self::RELATIONS)->paginate(20)->appends($filters);
            if ($entries->currentPage() > $entries->lastPage()) {
                return to_route('employer.pipeline.index', $filters + ['page' => $entries->lastPage()]);
            }
        }

        $results = compact('filters', 'counts', 'stages', 'entries', 'board');
        if ($request->expectsJson()) {
            return response()->json(['html' => view('employer.pipeline.results', $results)->render()]);
        }

        $openEntry = isset($data['entry']) ? PipelineEntry::accessibleTo($viewer)->findOrFail($data['entry']) : null;
        $canEdit = $viewer->can('applications.own.update');
        $candidates = $canEdit ? PipelineEntry::eligibleProfiles($viewer)->orderBy('display_name')
            ->get(['id', 'display_name', 'handle']) : collect();
        $openings = $canEdit ? $viewer->jobListings()->visible()->pluck('job_listings.id') : collect();
        $selected = $data['candidate'] ?? null;
        abort_if($selected && ! $candidates->contains('id', (int) $selected), 404);

        return view('employer.pipeline.index', $results + compact('openEntry', 'companies', 'jobs', 'canEdit', 'candidates', 'openings', 'selected'));
    }

    public function show(Request $request, int $entry): View
    {
        $viewer = $request->user();
        $card = PipelineEntry::accessibleTo($viewer)->with(self::RELATIONS)->findOrFail($entry);
        $history = $card->activities()->latest('id')->simplePaginate(15);
        $conversation = ContactRequest::conversationsFor($viewer)->where('sender_id', $viewer->id)
            ->where('candidate_profile_id', $card->candidate_profile_id)->where('employer_id', $card->employer_id)
            ->latest('id')->value('id');

        $interview = Interview::visibleTo($viewer)->where('pipeline_entry_id', $entry)->where('active_until', '>', now())->first();

        return view('employer.pipeline.details', compact('card', 'history', 'conversation', 'interview'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'candidate_profile_id' => 'required|integer|min:1',
            'job_listing_id' => 'required|integer|min:1',
            'stage' => ['required', Rule::enum(HiringStage::class)],
            'note' => 'nullable|string|max:3000',
        ]);

        $card = DB::transaction(function () use ($data, $request) {
            $viewer = $request->user();
            $listing = $viewer->jobListings()->visible()->lockForUpdate()->findOrFail($data['job_listing_id']);
            $profile = PipelineEntry::eligibleProfiles($viewer)->lockForUpdate()->findOrFail($data['candidate_profile_id']);
            $card = PipelineEntry::firstOrNew([
                'user_id' => $viewer->id, 'candidate_profile_id' => $profile->id, 'job_listing_id' => $listing->id,
            ]);
            if ($card->exists) {
                throw ValidationException::withMessages(['candidate_profile_id' => 'This candidate is already in the pipeline for that position.']);
            }
            $card->employer_id = $listing->employer_id;
            $card->stage = HiringStage::from($data['stage']);
            $card->saveOrFail();
            $card->record($card->stage);
            if (filled($data['note'] ?? null)) {
                $card->record(note: $data['note']);
            }

            return $card;
        });

        $url = route('employer.pipeline.index', ['listing' => $card->job_listing_id, 'view' => $request->input('view') === 'list' ? 'list' : 'board']);
        $request->session()->flash('notice', 'Candidate added to the recruiting pipeline.');
        $request->session()->flash('added_entry', $card->id);

        return $request->expectsJson() ? response()->json(['url' => $url], 201) : redirect()->to($url);
    }

    public function update(Request $request, int $entry): JsonResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'stage' => ['required_without:note', 'prohibits:note', Rule::enum(HiringStage::class)],
            'note' => ['required_without:stage', 'string', 'max:3000', 'regex:/[^\s\p{C}]/u'],
        ]);
        DB::transaction(function () use ($entry, $data, $request) {
            $card = $this->lockedEntry($request->user(), $entry, (int) $data['revision']);
            if (isset($data['stage'])) {
                $stage = HiringStage::from($data['stage']);
                if ($stage === $card->stage) {
                    return;
                }
                if ($card->follow_up_on && in_array($stage, PipelineEntry::CLOSED, true)) {
                    $card->changeFollowUp('cleared');
                }
                $card->record($stage, $card->stage);
                $card->stage = $stage;
            } else {
                $card->record(note: $data['note']);
            }
            $card->revision++;
            $card->saveOrFail();
        });

        return response()->json(['message' => isset($data['stage']) ? 'Moved to '.HiringStage::from($data['stage'])->label().'.' : 'Private note added.']);
    }

    public function followUp(Request $request, int $entry): JsonResponse
    {
        $today = now(PipelineEntry::TIMEZONE)->toDateString();
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'action' => 'required|in:schedule,complete,clear',
            'follow_up_on' => ['required_if:action,schedule', 'prohibited_unless:action,schedule', 'date_format:Y-m-d', 'after_or_equal:'.$today],
        ], ['follow_up_on.after_or_equal' => 'Choose today or a future date in Eastern time.']);

        $message = DB::transaction(function () use ($request, $entry, $data) {
            $card = $this->lockedEntry($request->user(), $entry, (int) $data['revision']);
            if (in_array($card->stage, PipelineEntry::CLOSED, true)) {
                throw ValidationException::withMessages(['action' => 'This position is closed for this candidate.']);
            }

            if ($data['action'] === 'schedule') {
                if ($card->follow_up_on?->toDateString() === $data['follow_up_on']) {
                    return 'Follow-up already scheduled for this date.';
                }
                $action = $card->follow_up_on ? 'rescheduled' : 'scheduled';
            } else {
                if (! $card->follow_up_on) {
                    throw ValidationException::withMessages(['action' => 'There is no follow-up to change.']);
                }
                $action = $data['action'] === 'complete' ? 'completed' : 'cleared';
            }
            $card->changeFollowUp($action, $data['follow_up_on'] ?? null);
            $card->revision++;
            $card->saveOrFail();

            return 'Follow-up '.$action.'.';
        });

        return response()->json(['message' => $message]);
    }

    public function remove(Request $request, int $entry): JsonResponse
    {
        $data = $request->validate(['revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $entry, $data) {
            $card = $this->lockedEntry($request->user(), $entry, (int) $data['revision']);
            if (Interview::visibleTo($request->user())->where('pipeline_entry_id', $entry)->where('active_until', '>', now())->exists()) {
                throw ValidationException::withMessages(['entry' => 'Cancel the active interview before removing this candidate.']);
            }
            $card->delete();
        });

        return response()->json(['message' => 'Candidate removed from this position.']);
    }

    private function lockedEntry(User $viewer, int $entry, int $revision): PipelineEntry
    {
        $card = PipelineEntry::accessibleTo($viewer)->lockForUpdate()->findOrFail($entry);
        if ($card->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'This entry changed in another window. Refresh before editing it again.']);
        }

        return $card;
    }
}
