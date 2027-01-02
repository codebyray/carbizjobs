<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

final class EmployerVerification extends Model
{
    public const RENEW_DAYS = 30;

    public const PROOF_DAYS = 7;

    public const STATUSES = [
        'checking' => 'Checks in progress', 'pending' => 'Awaiting review', 'approved' => 'Verified',
        'declined' => 'Declined', 'revoked' => 'Revoked', 'withdrawn' => 'Withdrawn',
        'expired' => 'Expired', 'replaced' => 'Renewed', 'invalidated' => 'Company changed',
    ];

    protected $hidden = ['code_hash', 'email', 'statement', 'feedback', 'dns_token', 'revocation_reason'];

    protected function casts(): array
    {
        return [
            'renewal' => 'boolean', 'email' => 'encrypted', 'statement' => 'encrypted', 'feedback' => 'encrypted',
            'revocation_reason' => 'encrypted', 'email_verified_at' => 'immutable_datetime', 'domain_verified_at' => 'immutable_datetime',
            'code_expires_at' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    public static function domainFor(Employer $company): ?string
    {
        $host = strtolower(rtrim((string) parse_url($company->website ?? '', PHP_URL_HOST), '.'));
        $host = preg_replace('/^www\./', '', $host);

        return str_contains($host, '.') && strlen('_carbizjobs.'.$host) <= 253
            && ! preg_match('/\.(invalid|localhost|local|test|\d+)$/', $host)
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            ? $host : null;
    }

    public function label(): string
    {
        return self::STATUSES[$this->status === 'approved' && $this->expires_at->lte(now()) ? 'expired' : $this->status];
    }

    #[Scope]
    protected function eligible(Builder $query): void
    {
        $query->whereHas('company', fn ($company) => $company
            ->whereColumn('employers.user_id', 'employer_verifications.owner_id')
            ->whereColumn('employers.name', 'employer_verifications.business_name')
            ->where('status', EmployerStatus::Active)
            ->whereHas('user', fn ($owner) => $owner->activePortalMember('employer', 'employer.dashboard.view')));
    }

    #[Scope]
    protected function current(Builder $query): void
    {
        $query->eligible()->where('status', 'approved')->where('expires_at', '>', now());
    }

    #[Scope]
    protected function reviewableBy(Builder $query, User $actor): void
    {
        $query->eligible()->where('owner_id', '!=', $actor->id)->where('status', 'pending');
    }

    public function purgeEvidence(): void
    {
        DB::table('employer_verification_documents')->where('verification_id', $this->id)->delete();
        $this->statement = $this->dns_token = $this->code_hash = $this->code_expires_at = $this->email = null;
    }

    public static function invalidate(Employer $company): void
    {
        self::where('employer_id', $company->id)->where(fn ($q) => $q->whereIn('status', ['checking', 'pending'])
            ->orWhere(fn ($q) => $q->where('status', 'approved')->where('expires_at', '>', now())))
            ->lockForUpdate()->get()->each(function (self $case) {
                $case->purgeEvidence();
                $case->status = 'invalidated';
                $case->save();
            });
    }
}
