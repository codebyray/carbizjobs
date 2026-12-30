<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

final class EmployerProspect extends Model
{
    public const STAGES = [
        'new' => 'New', 'contacted' => 'Contacted', 'interested' => 'Interested',
        'closed' => 'Closed', 'registered' => 'Registered',
    ];

    protected $fillable = ['name', 'contact', 'phone', 'email', 'city', 'state', 'source', 'stage', 'owner_id', 'follow_up_on'];

    protected $attributes = ['stage' => 'new', 'reminder_version' => 1];

    protected $casts = [
        'registered_at' => 'datetime', 'last_contact_at' => 'datetime', 'follow_up_on' => 'date',
        'owner_id' => 'integer', 'reminder_version' => 'integer',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProspectActivity::class);
    }

    public function invitation(): HasOne
    {
        return $this->hasOne(EarlyAccessInvitation::class, 'email', 'email')->where('role', 'employer');
    }

    public static function owners(): Collection
    {
        return User::permission('prospects.manage')->whereNotNull('email_verified_at')->orderBy('name')
            ->with(['roles.permissions', 'permissions'])->get(['id', 'name', 'status', 'email_verified_at'])
            ->filter(fn (User $staff) => NoticeTopic::Prospects->allowed($staff))->pluck('name', 'id');
    }

    public function open(): bool
    {
        return ! in_array($this->stage, ['closed', 'registered'], true);
    }

    public function scopeDue(Builder $query): void
    {
        $query->whereNotIn('stage', ['closed', 'registered'])->where('follow_up_on', '<', today('UTC')->addDay()->toDateString());
    }

    public function recordContact(): void
    {
        $this->last_contact_at = now();
        if ($this->stage === 'new') {
            $this->stage = 'contacted';
        }
        $this->save();
    }

    public function log(?User $actor, string $kind, ?string $body = null): void
    {
        $this->activities()->create(['actor_id' => $actor?->id, 'kind' => $kind, 'body' => $body]);
    }

    // Only the employer signup transaction may mark a prospect as registered.
    public static function registered(User $user): void
    {
        $prospect = self::where('email', $user->email)->whereNull('registered_at')->lockForUpdate()->first();
        if (! $prospect) {
            return;
        }

        $prospect->stage = 'registered';
        $prospect->user_id = $user->id;
        $prospect->registered_at = $user->created_at;
        $prospect->follow_up_on = null;
        $prospect->save();
        $prospect->log(null, 'registered');
    }

    public static function remind(bool $preview): int
    {
        $count = 0;
        self::due()->whereNotNull('owner_id')->with(['owner.roles.permissions', 'owner.permissions'])
            ->eachById(function (self $prospect) use ($preview, &$count) {
                if (! $prospect->owner || ! NoticeTopic::Prospects->allowed($prospect->owner)) {
                    return;
                }
                if ($preview || NoticeCenter::send($prospect->owner, NoticeTopic::Prospects,
                    'Employer follow-up due', 'Review your scheduled follow-up for prospect #'.$prospect->id.'.',
                    'admin.prospects.show', ['prospect' => $prospect->id],
                    'prospect-'.$prospect->id.'-'.$prospect->reminder_version,
                    ['version' => $prospect->reminder_version])) {
                    $count++;
                }
            });

        return $count;
    }
}
