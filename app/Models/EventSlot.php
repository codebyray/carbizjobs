<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class EventSlot extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }

    public function booking(): HasOne
    {
        return $this->hasOne(EventRegistration::class, 'slot_id');
    }

    public function label(string $zone): string
    {
        return $this->starts_at->setTimezone($zone)->format('M j · g:i A').' – '.$this->ends_at->setTimezone($zone)->format('g:i A T');
    }
}
