<?php

namespace App\Models;

use App\Models\Concerns\TargetsJob;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['visitor_id', 'referrer_host', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'])]
class JobClick extends Model
{
    use TargetsJob;

    // Use the same application clock as ListingView, independent of the MySQL time zone.
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
