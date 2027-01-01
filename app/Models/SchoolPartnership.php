<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SchoolPartnership extends Model
{
    protected $hidden = ['message'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(TradeSchool::class, 'trade_school_id');
    }

    #[Scope]
    protected function eligible(Builder $query): void
    {
        $query->whereHas('company', fn ($company) => $company->where('status', EmployerStatus::Active)
            ->whereColumn('employers.user_id', 'school_partnerships.owner_id')
            ->whereHas('user', fn ($user) => $user->activePortalMember('employer', 'employer.dashboard.view', ...TradeSchool::PERMISSIONS)));
    }
}
