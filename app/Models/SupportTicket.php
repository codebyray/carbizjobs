<?php

namespace App\Models;

use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

final class SupportTicket extends Model
{
    public const FEEDBACK = ['feedback' => 'General feedback', 'bug' => 'Bug report', 'idea' => 'Feature request'];

    public const SAFETY = [
        'appeal' => 'Account suspension appeal', 'dispute' => 'Employer verification dispute',
        'fraud' => 'Fraud or scam report', 'impersonation' => 'Company impersonation',
        'messaging_appeal' => 'Messaging restriction appeal',
    ];

    public const DECISIONS = ['accepted' => 'Appeal or dispute accepted', 'upheld' => 'Original decision upheld', 'confirmed' => 'Report confirmed', 'dismissed' => 'Report dismissed', 'inconclusive' => 'Insufficient evidence'];

    public function decisions(User $agent): array
    {
        if ($this->user_id === $agent->id) {
            return [];
        }

        $outcomes = match ($this->category) {
            'impersonation' => $agent->can(['employers.view', 'employers.update'])
                && ! Employer::whereKey($this->related_company_id)->where('user_id', $agent->id)->exists()
                    ? ['confirmed', 'dismissed', 'inconclusive'] : [],
            'messaging_appeal' => $agent->can(['messages.moderate', 'users.view', 'users.moderate']) ? ['accepted', 'upheld'] : [],
            'appeal' => $agent->can(['users.view', 'users.moderate']) ? ['accepted', 'upheld'] : [],
            'dispute' => $agent->can(['employers.view', 'employers.update']) ? ['accepted', 'upheld'] : [],
            'fraud' => $agent->can(['reports.view', 'jobs.moderate']) ? ['confirmed', 'dismissed', 'inconclusive'] : [],
            default => [],
        };

        return array_intersect_key(self::DECISIONS, array_flip($outcomes));
    }

    public const CATEGORIES = self::SAFETY + [
        'account' => 'Account & sign-in', 'search' => 'Job search & alerts',
        'applications' => 'Applications', 'company' => 'Company verification',
        'listing' => 'Job listings', 'billing' => 'Billing & upgrades',
        'technical' => 'Technical problem', 'other' => 'Other',
    ];

    public const STAFF_STATUSES = ['open', 'in_progress'];

    public const STATUSES = [
        'open' => 'Open', 'in_progress' => 'In progress', 'waiting' => 'Waiting for requester',
        'resolved' => 'Resolved', 'closed' => 'Closed',
    ];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    protected $hidden = ['guest_email', 'guest_name', 'access_version'];

    protected $attributes = ['status' => 'open', 'priority' => 'normal', 'revision' => 1, 'access_version' => 1];

    protected function casts(): array
    {
        return [
            'guest_email' => 'encrypted', 'guest_name' => 'encrypted', 'verified_at' => 'datetime',
            'last_activity_at' => 'datetime', 'first_response_at' => 'datetime', 'response_due_at' => 'datetime',
            'waiting_since' => 'datetime', 'reminded_at' => 'datetime',
            'overdue_alerted_at' => 'datetime', 'auto_closed_at' => 'datetime',
            'resolved_at' => 'datetime', 'revision' => 'integer', 'access_version' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function number(): string
    {
        return 'SUP-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function featureIdea(): BelongsTo
    {
        return $this->belongsTo(FeatureIdea::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }

    public function conversation(bool $staff): HasMany
    {
        return $this->messages()->when(! $staff, fn ($q) => $q->where('internal', false));
    }

    public function guest(): bool
    {
        return $this->guest_email !== null;
    }

    public function waitingForStaff(): bool
    {
        return in_array($this->status, self::STAFF_STATUSES, true);
    }

    // Only a public reply or a change of who owes a reply starts a new clock.
    public function startTurn(): void
    {
        $this->waiting_since = $this->status === 'waiting' ? now() : null;
        $this->reminded_at = null;
        $this->overdue_alerted_at = null;
        $this->auto_closed_at = null;
    }

    public function updateDeadline(): void
    {
        $this->response_due_at = $this->waitingForStaff() && $this->verified_at
            ? $this->last_activity_at->addHours(config('support.response_hours.'.$this->priority)) : null;
    }

    public static function queueCounts(User $agent): array
    {
        return (array) self::whereNotNull('verified_at')->whereIn('status', self::STAFF_STATUSES)
            ->toBase()->selectRaw('count(*) as active,
                count(case when assigned_to is null then 1 end) as unassigned,
                count(case when assigned_to = ? then 1 end) as mine,
                count(case when response_due_at < ? then 1 end) as overdue', [$agent->id, now()])->first();
    }

    public static function agents(): Builder
    {
        return User::where('status', UserStatus::Active)->whereNotNull('email_verified_at')
            ->permission('admin.access')->permission('support.manage')->orderBy('name');
    }

    public static function purgeUnverified(): void
    {
        self::whereNull('verified_at')->where('created_at', '<', now()->subDay())->eachById(function (self $ticket) {
            if (self::whereKey($ticket->id)->whereNull('verified_at')->delete()) {
                Storage::disk('local')->deleteDirectory('support/'.$ticket->reference);
            }
        });
    }
}
