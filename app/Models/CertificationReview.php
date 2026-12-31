<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CertificationReview extends Model
{
    public const CONSENT_VERSION = 1;

    public const CONSENT = 'I authorize Car Business Jobs review staff to inspect this certification, its dates and the selected document for this request only.';

    public const DECISIONS = [
        'approved' => 'Document reviewed',
        'needs_info' => 'More information requested',
        'declined' => 'Declined',
    ];

    public const TYPES = [
        'initial' => 'Initial review', 'renewal' => 'Renewal', 'resubmission' => 'Resubmission', 'appeal' => 'Appeal',
    ];

    public const STATUSES = ['pending' => 'Pending'] + self::DECISIONS + [
        'expired' => 'Expired before review', 'withdrawn' => 'Withdrawn', 'superseded' => 'Certification changed',
    ];

    protected $hidden = ['evidence_digest', 'appeal_reason', 'feedback', 'internal_note'];

    protected function casts(): array
    {
        return ['consented_at' => 'immutable_datetime', 'submitted_revision' => 'integer',
            'appeal_reason' => 'encrypted', 'feedback' => 'encrypted', 'internal_note' => 'encrypted', 'reviewed_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime', 'badge_visible' => 'boolean'];
    }

    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('status', 'approved')->whereNotNull('reviewed_at')->whereNull('superseded_at');
    }

    public function certification(): BelongsTo
    {
        return $this->belongsTo(CandidateCertification::class, 'candidate_certification_id');
    }

    public function previousReview(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_review_id');
    }

    public function appealable(): bool
    {
        return $this->status === 'declined' && $this->request_type !== 'appeal'
            && $this->reviewed_at && ! $this->superseded_at;
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    #[Scope]
    protected function visibleToReviewer(Builder $query, User $actor): void
    {
        $query->whereHas('certification.user', fn ($user) => $user->whereKeyNot($actor->id)
            ->activePortalMember('candidate', 'candidate.dashboard.view', 'profile.own.view'));
    }

    #[Scope]
    protected function awaitingReview(Builder $query): void
    {
        $query->where('status', 'pending')->where('consent_version', self::CONSENT_VERSION)
            ->whereHas('certification', fn ($item) => $item->current()->where('kind', 'ase')->whereNotNull('path'));
    }

    // Recheck the stored request, even when a caller loaded it before a withdrawal or edit.
    public function hasCurrentConsent(): bool
    {
        return $this->consentedDocument() !== null;
    }

    // Return the very bytes that were checked. Never reopen the file after checking consent.
    public function consentedDocument(): ?string
    {
        $request = self::query()->awaitingReview()->with('certification')->find($this->getKey());
        $item = $request?->certification;
        $bytes = $item?->readDocument();

        return $bytes !== null && $request->evidence_digest === self::digest($item, $bytes) ? $bytes : null;
    }

    public static function evidenceDigest(CandidateCertification $item): ?string
    {
        $bytes = $item->readDocument();

        return $bytes === null ? null : self::digest($item, $bytes);
    }

    private static function digest(CandidateCertification $item, string $bytes): string
    {
        return hash('sha256', json_encode($item->reviewDetails(), JSON_THROW_ON_ERROR).hash('sha256', $bytes));
    }
}
