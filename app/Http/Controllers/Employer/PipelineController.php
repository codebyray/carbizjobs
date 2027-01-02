<?php

namespace App\Http\Controllers\Employer;

use App\Enums\HiringStage;
use App\Models\ApplicationSubmission;
use App\Models\CandidateInterest;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\HiringMember;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\ContactOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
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
        'company:id,name', 'assignee:id,name', 'listing:id,title,status,expires_at,city,state_code,employer_id',
    ];

    private function relations(User $viewer): array
    {
        return [...self::RELATIONS,
            'profile' => fn ($q) => $q->select('id', 'user_id', 'display_name', 'headline', 'handle', 'city', 'state_code', 'photo')
                ->withCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)]),
            'submission' => fn ($q) => $q->readableByEmployer($viewer)->select('id', 'user_id', 'applicant', 'rejected_at', 'hired_at')
                ->withCount(['portfolioProjects' => fn ($projects) => $projects->readableBy($viewer)]),
        ];
    }

    private function interviewApplications(User $viewer, array $ids): Collection
    {
        if (! $ids || ! $viewer->can('applications.own.update')) {
            return new Collection;
        }

        return ApplicationSubmission::receivedBy($viewer)->contactable()->whereKey($ids)
            ->whereNull('hired_at')->whereNull('rejected_at')
            ->whereNotExists(JobOffer::undecidedOrAccepted()->whereNull('superseded_at')
                ->whereColumn('owner_id', 'application_submissions.owner_id')
                ->whereColumn('candidate_id', 'application_submissions.user_id')
                ->whereColumn('job_listing_id', 'application_submissions.job_listing_id'))
            ->withVisibleInterview($viewer)->with(['latestCommunication' => fn ($query) => $query
            ->select('application_communications.id', 'application_communications.application_submission_id', 'kind', 'answered_at')])
            ->get(['id', 'invited_at', 'interview_reply', 'replied_at'])->keyBy('id');
    }

    private function contactInterviewStatus(User $viewer): Builder
    {
        return Interview::visibleTo($viewer)->select('status')
            ->whereColumn('pipeline_entry_id', 'pipeline_entries.id')->latest('id')->limit(1);
    }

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
            'mine' => 'nullable|boolean',
            'entry' => 'nullable|integer|min:1',
            'candidate' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1|max:100000',
        ]);
        $filters = array_filter(Arr::except($data, ['page', 'candidate', 'entry']), fn ($value) => filled($value));
        $board = ($filters['view'] ?? 'board') === 'board';
        $companies = Employer::hiringFor($viewer)->orderBy('name')->get(['id', 'name']);
        $editable = $viewer->can('applications.own.update') ? Employer::hiringFor($viewer, true)->pluck('id') : collect();
        $jobs = JobListing::whereIn('employer_id', $companies->modelKeys())
            ->orderBy('title')->get(['job_listings.id', 'employer_id', 'title', 'job_listings.city', 'job_listings.state_code']);
        abort_if(isset($filters['company']) && ! $companies->contains((int) $filters['company']), 404);
        if (isset($filters['listing'])) {
            $job = $jobs->find((int) $filters['listing']);
            abort_if(! $job || (isset($filters['company']) && $job->employer_id !== (int) $filters['company']), 404);
        }

        $today = now(PipelineEntry::TIMEZONE)->toDateString();
        $query = PipelineEntry::forTeam($viewer)
            ->when($filters['mine'] ?? false, fn ($q) => $q->where('assigned_to', $viewer->id))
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
        $query->withExists('confirmedHire')->withCount(['activities as notes_count' => fn ($q) => $q->readableBy($viewer)->whereNotNull('note')->whereNull('recommendation')])->latest('updated_at')->latest('id');

        $query->addSelect([
            'last_contact_interview' => $this->contactInterviewStatus($viewer),
            'interview_id' => Interview::visibleTo($viewer)->select('id')
                ->where(fn ($meeting) => $meeting->whereColumn('pipeline_entry_id', 'pipeline_entries.id')
                    ->orWhereColumn('interviews.application_submission_id', 'pipeline_entries.application_submission_id'))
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
            $entries->load($this->relations($viewer));
        } else {
            $entries = $query->with($this->relations($viewer))->paginate(20)->appends($filters);
            if ($entries->currentPage() > $entries->lastPage()) {
                return to_route('employer.pipeline.index', $filters + ['page' => $entries->lastPage()]);
            }
        }

        $owned = $entries->where('user_id', $viewer->id)->whereIn('employer_id', $editable);
        $interviewApplications = $this->interviewApplications($viewer, $owned->pluck('application_submission_id')->filter()->all());
        $unconnected = $owned->whereNull('connection_id')->pluck('candidate_profile_id')->filter()->all();
        $contactOptions = ContactOptions::forProfiles($viewer, $unconnected, companyCard: true);
        $existingContacts = $unconnected ? ContactRequest::sentBy($viewer)
            ->whereIn('candidate_profile_id', $unconnected)->whereIn('status', ['accepted', 'pending'])
            ->with('company:id,name')->latest('id')->get(['id', 'candidate_profile_id', 'employer_id', 'status'])
            ->groupBy('candidate_profile_id') : collect();
        $results = compact('existingContacts', 'editable', 'filters', 'counts', 'stages', 'entries', 'board', 'interviewApplications', 'contactOptions');
        if ($request->expectsJson()) {
            return response()->json(['html' => view('employer.pipeline.results', $results)->render()]);
        }

        $openEntry = isset($data['entry']) ? PipelineEntry::forTeam($viewer)->findOrFail($data['entry']) : null;
        $canEdit = $viewer->can('applications.own.update') && ($companies->isEmpty() || $editable->isNotEmpty());
        $candidates = $canEdit ? PipelineEntry::eligibleProfiles($viewer)->orderBy('display_name')
            ->get(['id', 'display_name', 'handle']) : collect();
        $openings = $canEdit ? JobListing::whereIn('employer_id', $editable)->visible()->pluck('job_listings.id') : collect();
        $selected = $data['candidate'] ?? null;
        abort_if($selected && ! $candidates->contains('id', (int) $selected), 404);

        return view('employer.pipeline.index', $results + compact('openEntry', 'companies', 'jobs', 'canEdit', 'candidates', 'openings', 'selected'));
    }

    public function show(Request $request, int $entry): View
    {
        $viewer = $request->user();
        $card = PipelineEntry::forTeam($viewer)->withExists('confirmedHire')->with($this->relations($viewer))
            ->addSelect(['last_contact_interview' => $this->contactInterviewStatus($viewer)])->findOrFail($entry);
        $isOwner = $card->user_id === $viewer->id;
        $canEdit = $viewer->can('applications.own.update') && Employer::hiringFor($viewer, true)->whereKey($card->employer_id)->exists();
        $recruiters = $canEdit && ! $card->application_submission_id ? HiringMember::recruiters()->where('employer_id', $card->employer_id)->where('owner_id', $card->user_id)
            ->where('user_id', '!=', $card->profile->user_id)->with('user:id,name')->get() : collect();
        $history = $card->activities()->readableBy($viewer)->with(['actor:id,name', 'assignee:id,name', 'task:id,title', 'mentions:id,name'])->latest('id')->simplePaginate(15);
        $conversation = ! $isOwner || ! $card->profile ? null : ContactRequest::conversationsFor($viewer)->where('sender_id', $viewer->id)
            ->where('candidate_profile_id', $card->candidate_profile_id)->where('employer_id', $card->employer_id)
            ->latest('id')->value('id');

        $interview = ! $isOwner ? null : Interview::visibleTo($viewer)
            ->where(fn ($meeting) => $meeting->where('pipeline_entry_id', $entry)
                ->when($card->application_submission_id, fn ($q, $id) => $q->orWhere('application_submission_id', $id)))
            ->where('active_until', '>', now())->first();

        $interviewApplications = $this->interviewApplications($viewer, $isOwner && $card->application_submission_id ? [$card->application_submission_id] : []);

        return view('employer.pipeline.details', compact('interviewApplications', 'canEdit', 'isOwner', 'recruiters', 'card', 'history', 'conversation', 'interview'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'candidate_profile_id' => 'required|integer|min:1',
            'interest' => 'sometimes|integer|min:1',
            'job_listing_id' => 'required|integer|min:1',
            'stage' => ['required', Rule::enum(HiringStage::class)],
            'note' => 'nullable|string|max:3000',
        ]);

        $card = DB::transaction(function () use ($data, $request) {
            $viewer = $request->user();
            $listing = JobListing::visible()->whereHas('employer', fn ($q) => $q->hiringFor($viewer, true))->lockForUpdate()->findOrFail($data['job_listing_id']);
            $company = Employer::hiringFor($viewer, true)->lockForUpdate()->findOrFail($listing->employer_id);
            $this->lockRecruiter($company->id, $company->user_id, $viewer);
            if (isset($data['interest'])) {
                $entry = CandidateInterest::receivedBy($viewer)->where('employer_id', $company->id)
                    ->where('candidate_profile_id', $data['candidate_profile_id'])->lockForUpdate()->findOrFail($data['interest']);
                abort_unless($data['stage'] === HiringStage::Interested->value && PlatformSetting::option('candidate_directory')
                    && $entry->openings()->whereKey($listing)->exists(), 404);
                $profile = CandidateProfile::visibleTo($viewer)->where('discoverable', true)
                    ->where('user_id', $entry->user_id)->lockForUpdate()->findOrFail($entry->candidate_profile_id);
            } else {
                $profile = PipelineEntry::eligibleProfiles($viewer)->where('user_id', '!=', $company->user_id)->lockForUpdate()->findOrFail($data['candidate_profile_id']);
            }
            $card = PipelineEntry::firstOrNew([
                'user_id' => $company->user_id, 'candidate_profile_id' => $profile->id, 'job_listing_id' => $listing->id,
            ]);
            if ($card->exists || PipelineEntry::where('job_listing_id', $listing->id)->where('user_id', $company->user_id)
                ->whereHas('submission', fn ($q) => $q->where('user_id', $profile->user_id))->exists()) {
                throw ValidationException::withMessages(['candidate_profile_id' => 'This candidate is already in the pipeline for that position.']);
            }
            $card->employer_id = $listing->employer_id;
            $card->stage = HiringStage::from($data['stage']);
            $card->saveOrFail();
            $card->record($card->stage, actor: $viewer->id);
            if (filled($data['note'] ?? null)) {
                $card->record(note: $data['note'], actor: $viewer->id);
            }

            return $card;
        });

        $url = route('employer.pipeline.index', ['listing' => $card->job_listing_id, 'view' => $request->input('view') === 'list' ? 'list' : 'board']);
        $request->session()->flash('notice', 'Candidate added to the recruiting pipeline.');
        $request->session()->flash('added_entry', $card->id);

        return $request->expectsJson() ? response()->json(['url' => $url], 201) : redirect()->to($url);
    }

    public function advancement(Request $request, int $entry): RedirectResponse
    {
        $input = $request->validate(['revision' => 'required|integer|min:1', 'enabled' => 'required|boolean']);

        DB::transaction(function () use ($request, $entry, $input) {
            $card = $this->lockedEntry($request->user(), $entry, (int) $input['revision']);
            abort_unless($card->user_id === $request->user()->id, 403);
            $this->ensureUnconfirmed($card);
            if ($request->boolean('enabled') && in_array($card->stage, PipelineEntry::CLOSED, true)) {
                throw ValidationException::withMessages(['entry' => 'Reopen the pipeline card before enabling automatic updates.']);
            }
            if ($card->auto_advance !== $request->boolean('enabled')) {
                $card->auto_advance = $request->boolean('enabled');
                $card->revision++;
                $card->saveOrFail();
            }
        }, 3);

        return back(fallback: route('employer.pipeline.record', $entry))
            ->with('notice', $request->boolean('enabled') ? 'Automatic stage updates enabled.' : 'Automatic stage updates disabled.');
    }

    public function update(Request $request, int $entry): JsonResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'stage' => ['required_without:note', 'prohibits:note', Rule::enum(HiringStage::class)],
            'team_note' => 'sometimes|boolean|prohibits:stage',
            'note' => ['required_without:stage', 'string', 'max:3000', 'regex:/[^\s\p{C}]/u'],
        ]);
        DB::transaction(function () use ($entry, $data, $request) {
            $card = $this->lockedEntry($request->user(), $entry, (int) $data['revision']);
            if (isset($data['stage'])) {
                $stage = HiringStage::from($data['stage']);
                if ($stage === $card->stage) {
                    return;
                }
                $this->ensureUnconfirmed($card);
                $card->moveTo($stage, $request->user()->id);
            } else {
                $card->record(note: $data['note'], actor: $request->user()->id, team: $request->boolean('team_note'));
            }
            $card->revision++;
            $card->saveOrFail();
        });

        return response()->json(['message' => isset($data['stage']) ? 'Moved to '.HiringStage::from($data['stage'])->label().'.' : ($request->boolean('team_note') ? 'Team note added.' : 'Private note added.')]);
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
            $card->changeFollowUp($action, $data['follow_up_on'] ?? null, $request->user()->id);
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
            abort_unless($card->user_id === $request->user()->id, 403);
            if (Interview::visibleTo($request->user())->where('pipeline_entry_id', $entry)->where('active_until', '>', now())->exists()) {
                throw ValidationException::withMessages(['entry' => 'Cancel the active interview before removing this candidate.']);
            }
            $this->ensureUnconfirmed($card);
            $card->delete();
        });

        return response()->json(['message' => 'Candidate removed from this position.']);
    }

    public function assign(Request $request, int $entry): JsonResponse
    {
        $data = $request->validate(['revision' => 'required|integer|min:1', 'assigned_to' => 'present|nullable|integer|min:1']);
        DB::transaction(function () use ($request, $entry, $data) {
            $card = $this->lockedEntry($request->user(), $entry, (int) $data['revision']);
            $card->updateAssignment($data['assigned_to'], $request->user());
        }, 3);

        return response()->json(['message' => 'Assignment updated.']);
    }

    private function ensureUnconfirmed(PipelineEntry $card): void
    {
        if ($card->confirmedHire()->exists()) {
            throw ValidationException::withMessages(['entry' => 'A confirmed hire cannot be moved or removed.']);
        }
    }

    private function lockRecruiter(int $company, int $owner, User $viewer): void
    {
        if ($viewer->id !== $owner) {
            HiringMember::where('employer_id', $company)->where('owner_id', $owner)->where('user_id', $viewer->id)
                ->whereNotNull('accepted_at')->where('role', 'recruiter')->lockForUpdate()->firstOrFail();
        }
    }

    private function lockedEntry(User $viewer, int $entry, int $revision): PipelineEntry
    {
        $card = PipelineEntry::forTeam($viewer, true)->lockForUpdate()->findOrFail($entry);
        $this->lockRecruiter($card->employer_id, $card->user_id, $viewer);
        if ($card->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'This entry has changed. Refresh before editing it again.']);
        }

        return $card;
    }
}
