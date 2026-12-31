<?php

namespace App\Services;

use App\Enums\ApplicationStatus as Stage;
use App\Models\ApplicationSubmission;
use App\Models\ExternalJob;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Illuminate\Support\Collection;

final class ApplicationWorkspace
{
    private const RECEIPT = [
        'id', 'owner_id', 'job_listing_id', 'job_title', 'company_name', 'created_at', 'reviewed_at',
        'invited_at', 'interview_reply', 'rejected_at', 'withdrawn_at', 'hired_at',
    ];

    public const SOURCES = ['submission' => 'Quick Apply', 'tracker' => 'Tracked jobs'];

    public function board(User $user, array $filters): array
    {
        $today = now(JobApplication::TIMEZONE)->toDateString();
        $closed = ($filters['view'] ?? '') === 'closed';
        $stages = array_filter(Stage::cases(), fn ($stage) => $stage->closed() === $closed);
        $cards = collect();
        $columns = ['id', 'title', 'city', 'state_code', 'workplace'];
        $entries = $user->applications()->with([
            'jobListing' => fn ($jobs) => $jobs->visible()->select([...$columns, 'employer_id', 'is_confidential'])->with('employer:id,name'),
            'externalJob' => fn ($jobs) => $jobs->visible()->select([...$columns, 'job_source_id', 'company_name'])->with('source:id,name,attribution'),
        ])->latest('id')->get()->keyBy('id');
        $byJob = $entries->whereNotNull('job_listing_id')->keyBy('job_listing_id');
        $byReceipt = $entries->whereNotNull('application_submission_id')->keyBy('application_submission_id');
        $offers = $this->offers($user);

        // Project receipts into the board without creating tracker records on page load.
        foreach ($user->submissions()->get(self::RECEIPT) as $receipt) {
            $entry = $byReceipt->get($receipt->id) ?? $byJob->get($receipt->job_listing_id);
            if ($entry) {
                $entries->forget($entry->id);
            }
            $cards->push($this->card($entry, $receipt, $offers));
        }
        foreach ($entries as $entry) {
            $cards->push($this->card($entry, null, $offers));
        }

        $needle = mb_strtolower(trim($filters['q'] ?? ''));
        $cards = $cards->filter(fn ($card) => ($needle === '' || str_contains(mb_strtolower($card['title'].' '.$card['company'].' '.$card['job']), $needle))
            && (empty($filters['source']) || $card['source'] === $filters['source'])
            && (empty($filters['priority']) || $card['priority'] === $filters['priority'])
            && (empty($filters['due']) || ($card['follow'] && $card['follow'] <= $today)));
        $closedCount = $cards->filter(fn ($card) => $card['stage']->closed())->count();
        $activeCount = $cards->count() - $closedCount;
        $lanes = $cards->filter(fn ($card) => $card['stage']->closed() === $closed)
            ->sortBy(fn ($card) => [
                array_search($card['priority'], array_keys(JobApplication::PRIORITIES)),
                $card['follow'] ?? '9999-12-31', -$card['updated'], $card['key'],
            ])->groupBy(fn ($card) => $card['stage']->value);

        return compact('filters', 'closed', 'stages', 'lanes', 'today', 'closedCount', 'activeCount');
    }

    /** Resolve only the signed-in user's private record. Caller locks inside the save transaction. */
    public function resolve(User $user, string $source, int $id, bool $lock = false): array
    {
        $query = $user->applications();
        if ($lock) {
            $query->lockForUpdate();
        }
        $receipt = null;
        if ($source === 'submission') {
            $receipt = $user->submissions()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id, self::RECEIPT);
            $entry = $query->where(fn ($q) => $q->where('application_submission_id', $receipt->id)
                ->when($receipt->job_listing_id, fn ($q, $job) => $q->orWhere('job_listing_id', $job)))->first();
        } else {
            $entry = $query->findOrFail($id);
        }

        return [$entry, $receipt];
    }

    public function details(User $user, ?JobApplication $entry, ?ApplicationSubmission $receipt): array
    {
        if ($entry && ! $receipt) {
            $entry = $user->applications()->withListing()->findOrFail($entry->id);
        }

        return $this->card($entry, $receipt, $receipt ? $this->offers($user) : collect());
    }

    public function revision(?JobApplication $entry, ?ApplicationSubmission $receipt): string
    {
        return hash('sha256', serialize([$entry?->getRawOriginal(), $receipt?->getRawOriginal()]));
    }

    private function offers(User $user): Collection
    {
        return JobOffer::visibleTo($user)->where('candidate_id', $user->id)
            ->whereNull('superseded_at')->undecidedOrAccepted()
            ->get(['owner_id', 'job_listing_id', 'hired_at'])->keyBy(fn ($offer) => $offer->owner_id.'-'.$offer->job_listing_id);
    }

    private function card(?JobApplication $entry, ?ApplicationSubmission $receipt, Collection $offers): array
    {
        $listing = $receipt ? null : $entry->listing();
        $job = $receipt?->job_title ?? $listing?->title;
        $company = $receipt?->company_name ?? ($listing instanceof JobListing ? $listing->publicCompanyName()
            : ($listing?->company_name ?? $entry?->private_company ?? 'Listing unavailable'));
        $source = $receipt ? 'submission' : 'tracker';
        $id = $receipt?->id ?? $entry->id;
        $stage = $entry?->status;
        $actual = null;
        if ($receipt) {
            $offer = $offers->get($receipt->owner_id.'-'.$receipt->job_listing_id);
            $actual = $receipt->status();
            $progress = match (true) {
                (bool) $receipt->withdrawn_at => Stage::Archived,
                (bool) $receipt->rejected_at => Stage::Rejected,
                (bool) ($receipt->hired_at || $offer?->hired_at) => Stage::Hired,
                (bool) $offer => Stage::Offer,
                $receipt->invited_at && $receipt->interview_reply !== 'declined' => Stage::Interviewing,
                default => Stage::Applied,
            };
            if ($progress === Stage::Offer || $progress === Stage::Hired) {
                $actual = $progress->label();
            }
            // An automatic bookmark must not hide a later application or decision.
            if (! $entry || ($stage === Stage::Saved && ! $entry->application_submission_id)) {
                $stage = $progress;
            }
        }

        return compact('source', 'id', 'stage', 'company', 'job', 'actual') + [
            'key' => $source.'-'.$id,
            'revision' => $this->revision($entry, $receipt),
            'tracked' => $entry !== null,
            'title' => $entry?->label ?: ($job ?? 'Listing unavailable'),
            'origin' => $receipt ? 'Quick Apply' : ($entry->private_company ? 'Outside job' : ($entry->external_job_id ? 'Partner' : 'Tracker')),
            'via' => $listing instanceof ExternalJob ? ($listing->source->attribution ?: $listing->source->name) : null,
            'priority' => $entry?->priority ?? 'normal',
            'follow' => $entry?->follow_up_on?->toDateString(),
            'updated' => ($entry?->updated_at ?? $receipt?->created_at ?? now())->timestamp,
            'applied' => $entry?->applied_on?->toDateString() ?? $receipt?->created_at->setTimezone(JobApplication::TIMEZONE)->toDateString(),
            'hasNotes' => $entry?->getRawOriginal('notes') !== null,
            'url' => $receipt ? route('candidate.submissions.show', $receipt) : $listing?->publicUrl('saved'),
        ];
    }
}
