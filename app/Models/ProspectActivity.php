<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ProspectActivity extends Model
{
    public const CHANNELS = [
        'note' => 'Private note', 'call' => 'Phone call', 'email' => 'Email',
        'meeting' => 'Meeting', 'social' => 'Social message', 'other' => 'Other contact',
    ];

    public const EVENTS = self::CHANNELS + [
        'created' => 'Prospect added', 'updated' => 'Details updated',
        'invite' => 'Employer invitation queued', 'founding' => 'Founding employer invitation queued',
        'registered' => 'Employer registered', 'follow-up' => 'Follow-up updated',
    ];

    protected $fillable = ['actor_id', 'kind', 'body'];

    protected $hidden = ['body'];

    protected $casts = ['body' => 'encrypted'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
