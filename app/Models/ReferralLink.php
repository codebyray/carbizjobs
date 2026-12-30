<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ReferralLink extends Model
{
    protected $fillable = ['scope', 'user_id', 'employer_id', 'role', 'code'];

    protected $hidden = ['code', 'scope'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public function eligible(): bool
    {
        $owner = $this->owner;
        if (! $owner?->hasVerifiedEmail() || $owner->can('admin.access')) {
            return false;
        }

        return $this->role === 'candidate'
            ? $owner->can('candidate-portal')
            : $owner->can(['employer-portal', 'company.own.view'])
                && $this->company?->status === EmployerStatus::Active && $this->company->user_id === $owner->id;
    }

    public static function issue(User $owner, ?Employer $company): self
    {
        $role = $company ? 'employer' : 'candidate';
        $scope = $role.'-'.$owner->id.'-'.($company?->id ?? 0);

        return self::firstOrCreate(['scope' => $scope], [
            'user_id' => $owner->id, 'employer_id' => $company?->id, 'role' => $role,
            'code' => bin2hex(random_bytes(20)),
        ]);
    }
}
