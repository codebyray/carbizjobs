<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

final class ContentDispute extends Model
{
    public const KINDS = ['appeal' => 'Moderation appeal', 'endorsement' => 'Skill endorsement', 'ownership' => 'Portfolio ownership'];

    public const STATUSES = [
        'open' => 'Awaiting review', 'waiting' => 'More information needed', 'replied' => 'Response received',
        'accepted' => 'Accepted', 'declined' => 'Declined', 'closed' => 'Closed without action',
    ];

    protected $attributes = ['version' => 1, 'status' => 'open'];

    protected $hidden = ['label', 'history', 'target'];

    protected function casts(): array
    {
        return ['label' => 'encrypted', 'history' => 'encrypted:array', 'resolved_at' => 'datetime', 'version' => 'integer'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ProfileReport::class, 'profile_report_id');
    }

    public function endorsement(): BelongsTo
    {
        return $this->belongsTo(SkillEndorsement::class, 'skill_endorsement_id');
    }

    #[Scope]
    protected function reviewableBy(Builder $query, User $user): void
    {
        $query->where('requester_id', '!=', $user->id)
            ->where(fn ($q) => $q->whereNull('endorser_id')->orWhere('endorser_id', '!=', $user->id))
            ->whereDoesntHave('report.disputes', fn ($q) => $q->where('requester_id', $user->id))
            ->whereHas('profile', fn ($q) => $q->where('user_id', '!=', $user->id));
    }

    // Call with the candidate profile locked. Repeated submissions never reopen a resolved case.
    public static function file(User $user, CandidateProfile $profile, string $kind, string $target,
        string $label, string $message, ?ProfileReport $report = null, ?SkillEndorsement $endorsement = null): self
    {
        if (self::where('requester_id', $user->id)->where('target', $target)->exists()) {
            throw ValidationException::withMessages(['message' => 'You already opened a case for this item. Check Disputes & appeals for updates.']);
        }
        $case = new self;
        $case->requester()->associate($user);
        $case->profile()->associate($profile);
        $case->report()->associate($report);
        $case->endorsement()->associate($endorsement);
        $case->endorser_id = $endorsement?->contact->sender_id;
        $case->kind = $kind;
        $case->target = $target;
        $case->label = $label;
        $case->record('open', $message);
        $case->notifyStaff();

        return $case;
    }

    public function record(string $status, string $message): void
    {
        $this->status = $status;
        $this->history = [...($this->history ?? []), ['status' => $status, 'message' => $message, 'at' => now()->toISOString()]];
        if ($this->exists) {
            $this->version++;
        }
        $this->saveOrFail();
    }

    public function notifyStaff(): void
    {
        $excluded = [$this->requester_id, $this->profile->user_id, $this->endorser_id];
        if ($this->kind === 'appeal') {
            $excluded = array_merge($excluded, $this->report->disputes()->pluck('requester_id')->all());
        }
        NoticeCenter::admins(NoticeTopic::DisputeQueue, 'Content dispute ready for review',
            'Open the private case to review the submission.', 'admin.disputes.index', ['case' => $this->id],
            array_filter($excluded), 'case-'.$this->id.'-'.$this->version);
    }
}
