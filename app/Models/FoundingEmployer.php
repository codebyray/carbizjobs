<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FoundingEmployer extends Model
{
    protected $casts = ['applied_at' => 'immutable_datetime', 'enrolled_at' => 'immutable_datetime'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(CompanySubscription::class, 'company_subscription_id');
    }

    public static function enrolledCount(): int
    {
        // Recognition outlasts the complimentary plan. The company still occupies a place.
        return self::where('status', 'active')->whereHas('company')->count();
    }
}
