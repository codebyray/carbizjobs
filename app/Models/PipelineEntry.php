<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use App\Enums\HiringStage;
use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class PipelineEntry extends Model
{
    public const TIMEZONE = 'America/New_York';

    public const CLOSED = [HiringStage::Hired, HiringStage::Rejected];

    protected $fillable = ['user_id', 'candidate_profile_id', 'job_listing_id'];

    protected function casts(): array
    {
        return ['auto_advance' => 'boolean', 'stage' => HiringStage::class, 'revision' => 'integer', 'follow_up_on' => 'immutable_date'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function followUpLabel(): string
    {
        $date = $this->follow_up_on->toDateString();
        $today = now(self::TIMEZONE)->toDateString();

        return match (true) {
            $date < $today => 'Overdue · '.$this->follow_up_on->format('M j'),
            $date === $today => 'Due today',
            default => 'Follow up · '.$this->follow_up_on->format('M j'),
        };
    }

    public function confirmedHire(): HasOne
    {
        return $this->hasOne(JobOffer::class)->whereNotNull('hired_at');
    }

    public function moveTo(HiringStage $stage, int $actor, bool $automatic = false): void
    {
        if ($this->follow_up_on && in_array($stage, self::CLOSED, true)) {
            $this->changeFollowUp('cleared', actor: $actor);
        }
        if ($this->stage !== $stage) {
            $this->record($stage, $this->stage, actor: $actor, automatic: $automatic);
            $this->stage = $stage;
        }
    }

    public function changeFollowUp(string $action, ?string $date = null, ?int $actor = null): void
    {
        $activity = new PipelineActivity;
        $activity->actor_id = $actor ?? $this->user_id;
        $activity->follow_up_action = $action;
        $activity->follow_up_on = $date ?? $this->follow_up_on;
        $this->activities()->save($activity);
        $this->follow_up_on = $date;
        $this->follow_up_reminded_at = $this->overdue_reminded_at = null;
    }

    public function updateAssignment(?int $id, User $actor): void
    {
        // Only the owner can grant access to an attached application.
        abort_if($this->application_submission_id && $actor->id !== $this->user_id, 403);
        $candidate = $this->application_submission_id ? $this->submission()->value('user_id') : $this->profile->user_id;
        $assignee = $id ? HiringMember::recruiters()->where('owner_id', $this->user_id)
            ->where('employer_id', $this->employer_id)->where('user_id', $id)
            ->where('user_id', '!=', $candidate)->lockForUpdate()->firstOrFail()->user : null;
        if ($this->assigned_to === $assignee?->id) {
            return;
        }
        $this->assignRecruiter($assignee, $actor);
        if ($assignee && ! $assignee->is($actor)) {
            NoticeCenter::send($assignee, NoticeTopic::HiringTeam, 'New recruiting assignment', 'Open your pipeline to review the candidate and follow-up date.',
                'employer.pipeline.index', ['entry' => $this->id]);
        }
    }

    public function assignRecruiter(?User $assignee, User $actor): void
    {
        if ($this->assigned_to && $this->application_submission_id && ! $this->profile) {
            // On an application-only card the previous recruiter immediately loses card access.
            $this->tasks()->where('assignee_id', $this->assigned_to)->where('status', 'open')
                ->lockForUpdate()->eachById(fn (RecruitingTask $task) => $task->returnToOwner($this->user_id, $actor));
        }
        $this->assigned_to = $assignee?->id;
        $this->revision++;
        $this->save();
        $this->activities()->forceCreate(['actor_id' => $actor->id, 'assignment' => true, 'assignee_id' => $assignee?->id]);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    #[Scope]
    protected function forTeam(Builder $query, User $viewer, bool $edit = false): void
    {
        $query->whereHas('company', fn ($q) => $q->hiringFor($viewer, $edit)->whereColumn('employers.user_id', 'pipeline_entries.user_id'))
            ->whereHas('listing', fn ($q) => $q->whereColumn('job_listings.employer_id', 'pipeline_entries.employer_id'))
            ->where(fn ($source) => $source
                ->whereHas('profile', fn ($q) => $q->where('candidate_profiles.user_id', '!=', $viewer->id)
                    ->whereColumn('candidate_profiles.user_id', '!=', 'pipeline_entries.user_id'))
                ->orWhere(fn ($applied) => $applied
                    ->where(fn ($people) => $people->where('pipeline_entries.user_id', $viewer->id)
                        ->orWhere('assigned_to', $viewer->id))
                    ->whereHas('submission', fn ($s) => $s->whereNull('withdrawn_at')
                        ->whereColumn('application_submissions.owner_id', 'pipeline_entries.user_id')
                        ->whereColumn('application_submissions.job_listing_id', 'pipeline_entries.job_listing_id')
                        ->where('application_submissions.user_id', '!=', $viewer->id))));
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ApplicationSubmission::class, 'application_submission_id');
    }

    public function candidateName(): string
    {
        $readable = $this->getRelations()['submission'] ?? null;

        return $this->profile?->display_name ?? $readable?->applicant['name'] ?? 'Applicant #'.$this->application_submission_id;
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id')->shared();
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(RecruitingTask::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(PipelineActivity::class);
    }

    #[Scope]
    protected function accessibleTo(Builder $query, User $viewer): void
    {
        $query->where('pipeline_entries.user_id', $viewer->id)->forTeam($viewer);
    }

    public static function eligibleProfiles(User $viewer): Builder
    {
        return CandidateProfile::visibleTo($viewer)->where('user_id', '!=', $viewer->id)
            ->where(fn ($q) => $q->whereHas('saves', fn ($s) => $s->where('user_id', $viewer->id))
                ->orWhereHas('contactRequests', fn ($c) => $c->where('sender_id', $viewer->id)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->whereHas('company', fn ($company) => $company->where('user_id', $viewer->id)->where('status', EmployerStatus::Active))));
    }

    public function record(?HiringStage $stage = null, ?HiringStage $previous = null, ?string $note = null, ?int $actor = null, bool $team = false, bool $automatic = false): void
    {
        $activity = new PipelineActivity;
        $activity->actor_id = $automatic ? null : ($actor ?? $this->user_id);
        $activity->automatic = $automatic;
        $activity->team_note = $team;
        $activity->stage = $stage;
        $activity->previous_stage = $previous;
        $activity->note = $note;
        $this->activities()->save($activity);
    }
}
