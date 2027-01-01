<?php

namespace App\Http\Controllers\Employer;

use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\ContactRequest;
use App\Models\Finalist;
use App\Models\HiringMember;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineActivity;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FinalistController
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $filters = $request->validate([
            'listing' => 'nullable|integer|min:1',
            'status' => ['nullable', Rule::in([...array_keys(Finalist::STATUSES), 'mine', 'pending'])],
        ]);
        $query = Finalist::visibleTo($viewer);
        $jobs = JobListing::whereIn('id', (clone $query)->distinct()->pluck('job_listing_id'))
            ->with('employer:id,name,user_id')->orderBy('title')->get(['id', 'title', 'employer_id']);
        if (isset($filters['listing'])) {
            $query->where('job_listing_id', $filters['listing']);
        }
        if ($status = $filters['status'] ?? null) {
            if (in_array($status, ['mine', 'pending'], true)) {
                $query->whereHas('reviews', fn ($q) => $q->pending()
                    ->when($status === 'mine', fn ($q) => $q->where('reviewer_id', $viewer->id)));
            } else {
                $query->where('status', $status);
            }
        }
        $finalists = $query->with(['listing.employer:id,name', 'submission', 'card.profile', 'card.submission',
            'reviews' => fn ($q) => $q->select('id', 'finalist_id', 'reviewer_id', 'round', 'due_on', 'submitted_at')
                ->whereNull('cancelled_at')->orderBy('due_on')])
            ->latest('updated_at')->orderByDesc('id')->paginate(12)->appends($filters);

        return response()->view('employer.finalists.index', compact('finalists', 'jobs', 'filters', 'viewer'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $source, int $id): RedirectResponse
    {
        $owner = $request->user();
        $finalist = DB::transaction(function () use ($owner, $source, $id) {
            $card = $source === 'pipeline' ? PipelineEntry::accessibleTo($owner)->lockForUpdate()->findOrFail($id) : null;
            $entry = $card && ! $card->application_submission_id ? null
                : ApplicationSubmission::receivedBy($owner)->lockForUpdate()->findOrFail($card?->application_submission_id ?? $id);
            $job = $entry?->job_listing_id ?? $card->job_listing_id;
            $candidate = $entry?->user_id ?? $card->profile->user_id;
            abort_if($candidate === $owner->id || ($card && $card->job_listing_id !== $job), 404);
            // Serialize nominations through the position even if two source records exist.
            JobListing::whereHas('employer', fn ($q) => $q->where('user_id', $owner->id))
                ->lockForUpdate()->findOrFail($job);
            $existing = Finalist::where('owner_id', $owner->id)->where('job_listing_id', $job)
                ->where('candidate_id', $candidate)->lockForUpdate()->first();
            if ($existing) {
                return Finalist::visibleTo($owner)->findOrFail($existing->id);
            }
            $item = Finalist::forceCreate([
                'owner_id' => $owner->id, 'job_listing_id' => $job, 'candidate_id' => $candidate,
                'application_submission_id' => $entry?->id, 'pipeline_entry_id' => $entry ? null : $card->id,
            ]);
            $this->ensureActive($item);
            $item->decisions()->forceCreate(['round' => 1, 'status' => 'review']);

            return $item;
        }, 3);

        return to_route('employer.finalists.show', $finalist)->with('notice', $finalist->wasRecentlyCreated
            ? 'Added to finalists. The candidate was not contacted.' : 'Already on the finalist list for this job.');
    }

    public function show(Request $request, int $id): Response
    {
        $viewer = $request->user();
        $item = Finalist::visibleTo($viewer)->findOrFail($id);
        $owner = $item->owner_id === $viewer->id;
        $active = $item->canReview();
        $open = $active && in_array($item->status, Finalist::OPEN, true);
        $reviews = $item->reviews()->where('round', $item->round)->whereNull('cancelled_at')
            ->when(! $owner, fn ($q) => $q->where('reviewer_id', $viewer->id))
            ->with('reviewer:id,name')->orderBy('due_on')->get();
        $people = collect();
        $history = collect();
        $offer = null;
        $prepare = false;
        if ($owner) {
            $history = $item->decisions()->latest('id')->get();
            if ($open) {
                $entry = $item->application();
                $ids = HiringMember::recruiters()->where('owner_id', $viewer->id)
                    ->where('employer_id', $item->listing->employer_id)->where('user_id', '!=', $item->candidate_id)
                    ->when($entry, fn ($q) => $q->where('user_id', $entry->share_with_recruiter ? $entry->pipelineEntry?->assigned_to : null))
                    ->pluck('user_id')->push($viewer->id);
                $people = User::activePortalMember('employer', ...[...HiringMember::PERMISSIONS, 'applications.own.update'])
                    ->whereKey($ids)->orderBy('name')->get(['id', 'name'])->keyBy('id');
            }
            if ($item->status === 'offer' && $viewer->can('use-offers')) {
                $offer = JobOffer::visibleTo($viewer)->where('owner_id', $viewer->id)->where('candidate_id', $item->candidate_id)
                    ->where('job_listing_id', $item->job_listing_id)->whereNull('superseded_at')->latest('id')->first();
                $prepare = ! $offer && $active && $this->offerEligible($viewer, $item);
            }
        }
        $past = $owner ? $item->reviews()->where('round', '<', $item->round)->whereNotNull('submitted_at')
            ->with('reviewer:id,name')->latest('submitted_at')->get() : collect();

        return response()->view('employer.finalists.show', compact('viewer', 'item', 'owner', 'open', 'active', 'reviews',
            'people', 'history', 'past', 'offer', 'prepare'))->header('Cache-Control', 'private, no-store');
    }

    private function offerEligible(User $owner, Finalist $item): bool
    {
        if ($entry = $item->application()) {
            return ApplicationSubmission::contactable()->whereKey($entry->id)->exists();
        }

        if (ApplicationSubmission::where('owner_id', $owner->id)->where('user_id', $item->candidate_id)
            ->where('job_listing_id', $item->job_listing_id)
            ->where(fn ($q) => $q->whereNotNull('withdrawn_at')->orWhereNotNull('rejected_at')->orWhereNotNull('hired_at'))->exists()) {
            return false;
        }

        return ContactRequest::conversationsFor($owner)->where('sender_id', $owner->id)
            ->where('employer_id', $item->listing->employer_id)->where('candidate_profile_id', $item->card->candidate_profile_id)->exists()
            && ! $owner->messagingPauseUntil() && ! $item->card->profile->user->messagingPauseUntil();
    }

    public function assign(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'reviewer' => 'required|integer|min:1',
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(PipelineEntry::TIMEZONE)->toDateString()],
        ]);
        DB::transaction(function () use ($request, $id, $data) {
            $item = $this->lockOwner($request, $id);
            $this->ensureOpen($item);
            $reviewer = User::activePortalMember('employer', ...[...HiringMember::PERMISSIONS, 'applications.own.update'])
                ->findOrFail($data['reviewer']);
            Finalist::sourceFor($reviewer)->findOrFail($id);
            if ($item->reviews()->where('round', $item->round)->whereNull('cancelled_at')->where('reviewer_id', $reviewer->id)->exists()) {
                throw ValidationException::withMessages(['reviewer' => 'This reviewer is already included in this round.']);
            }
            $review = $item->reviews()->forceCreate(['round' => $item->round, 'reviewer_id' => $reviewer->id, 'due_on' => $data['due_on']]);
            $item->increment('revision');
            if (! $reviewer->is($request->user())) {
                $review->notifyReviewer($reviewer);
            }
        }, 3);

        return to_route('employer.finalists.show', $id)->with('notice', 'Evaluation requested.');
    }

    public function cancel(Request $request, int $id, int $review): RedirectResponse
    {
        DB::transaction(function () use ($request, $id, $review) {
            $item = $this->lockOwner($request, $id);
            $item->reviews()->pending()->where('round', $item->round)->lockForUpdate()->findOrFail($review)
                ->forceFill(['cancelled_at' => now()])->save();
            $item->increment('revision');
        }, 3);

        return to_route('employer.finalists.show', $id)->with('notice', 'Evaluation request cancelled.');
    }

    public function submit(Request $request, int $id, int $review): RedirectResponse
    {
        $data = $request->validate([
            'recommendation' => ['required', Rule::in(array_keys(PipelineActivity::RECOMMENDATIONS))],
            'feedback' => ['required', 'string', 'max:3000', 'regex:/[^\s\p{C}]/u'],
        ]);
        DB::transaction(function () use ($request, $id, $review, $data) {
            $viewer = $request->user();
            $item = Finalist::visibleTo($viewer)->lockForUpdate()->findOrFail($id);
            $this->ensureOpen($item);
            $item->reviews()->pending()->where('round', $item->round)->where('reviewer_id', $viewer->id)
                ->lockForUpdate()->findOrFail($review)->forceFill($data + ['submitted_at' => now()])->save();
            $item->increment('revision');
            if ($item->owner_id !== $viewer->id) {
                NoticeCenter::send(User::find($item->owner_id), NoticeTopic::HiringTeam, 'Finalist evaluation received',
                    'Open the finalist review to read the recommendation.', 'employer.finalists.show', ['id' => $item->id]);
            }
        }, 3);

        return to_route('employer.finalists.show', $id)->with('notice', 'Evaluation submitted.');
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Finalist::STATUSES))],
            'reason' => ['required', 'string', 'max:2000', 'regex:/[^\s\p{C}]/u']]);
        DB::transaction(function () use ($request, $id, $data) {
            $item = $this->lockOwner($request, $id);
            $this->ensureActive($item);
            $open = in_array($item->status, Finalist::OPEN, true);
            if ($data['status'] === $item->status || (! $open && $data['status'] !== 'review')) {
                throw ValidationException::withMessages(['status' => 'Choose a different decision or reopen the review first.']);
            }
            if (! $open) {
                $item->round++;
            }
            if (! in_array($data['status'], Finalist::OPEN, true)) {
                $item->reviews()->pending()->update(['cancelled_at' => now()]);
            }
            $item->status = $data['status'];
            $item->revision++;
            $item->save();
            $item->decisions()->forceCreate($data + ['round' => $item->round]);
        }, 3);

        return to_route('employer.finalists.show', $id)->with('notice', 'Internal decision recorded. No candidate message was sent.');
    }

    private function lockOwner(Request $request, int $id): Finalist
    {
        $revision = $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        $item = Finalist::visibleTo($request->user())->where('owner_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
        if ($item->revision !== (int) $revision) {
            throw ValidationException::withMessages(['revision' => 'The review changed. Check the latest evaluations and try again.']);
        }

        return $item;
    }

    private function ensureActive(Finalist $item): void
    {
        if (! $item->canReview()) {
            throw ValidationException::withMessages(['status' => 'This application or pipeline card is closed.']);
        }
    }

    private function ensureOpen(Finalist $item): void
    {
        $this->ensureActive($item);
        abort_unless(in_array($item->status, Finalist::OPEN, true), 404);
    }
}
