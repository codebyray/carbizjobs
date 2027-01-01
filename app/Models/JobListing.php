<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use App\Enums\LinkType;
use App\Enums\ListingStatus;
use App\Enums\PayBasis;
use App\Enums\PromotionType;
use App\Enums\UserStatus;
use App\Enums\Workplace;
use App\Models\Concerns\HasListingDetails;
use App\Rules\PublicWebLink;
use App\Support\AutomotiveDetails;
use App\Support\DemoEnvironment;
use App\Support\JobIdentity;
use App\Support\JobQualifications;
use App\Support\ScreeningQuestions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'title', 'summary', 'description', 'job_category_id', 'employment_type_id',
    'city', 'state_code', 'zip_code', 'eligible_states', 'workplace',
    'apply_url', 'link_type', 'application_questions', 'pay_min_cents', 'pay_max_cents', 'pay_basis',
    'pay_notes', 'benefits', 'is_confidential', ...AutomotiveDetails::FIELDS,
])]
class JobListing extends Model
{
    use HasFactory, HasListingDetails, SoftDeletes;

    public const DURATION_DAYS = 30;

    public const MAX_QUESTIONS = 3;

    public const STATUS_SQL = "case when job_listings.status = 'published' and job_listings.expires_at <= ? then 'expired' else job_listings.status end";

    protected $attributes = [
        'status' => 'draft',
        'workplace' => 'onsite',
        'link_type' => 'apply',
    ];

    protected function casts(): array
    {
        return [
            ...AutomotiveDetails::casts(),
            'workplace' => Workplace::class,
            'eligible_states' => 'array',
            'link_type' => LinkType::class,
            'application_questions' => 'array',
            'pay_basis' => PayBasis::class,
            'first_submitted_at' => 'datetime',
            'first_published_at' => 'datetime',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'auto_renew' => 'boolean',
            'confirmed_open_at' => 'datetime',
            'stale_reminded_at' => 'datetime',
            'link_checked_at' => 'datetime',
            'feed_deadline' => 'datetime',
            'feed_term_ends_at' => 'datetime',
            'status' => ListingStatus::class,
            'is_confidential' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function locationListings(): HasMany
    {
        return $this->hasMany(self::class, 'location_group_id', 'location_group_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ModerationReview::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ApplicationSubmission::class);
    }

    public function acceptsOnSite(): bool
    {
        return $this->isSample() ? DemoEnvironment::enabled() : $this->link_type === LinkType::OnSite;
    }

    public function hasScreening(): bool
    {
        return $this->screeningQuestions() !== [] || JobQualifications::criteria($this) !== [];
    }

    public function screeningQuestions(): array
    {
        return ScreeningQuestions::definitions($this->application_questions);
    }

    // Bind the form to what the candidate reviewed, including confidential recipients.
    public function applicationVersion(User $candidate): string
    {
        return hash_hmac('sha256', json_encode([
            $this->id, $this->title, $this->published_at?->timestamp,
            // Keep plain prompts unchanged and normalize structured keys after a MySQL round trip.
            is_array($this->application_questions[0] ?? null) ? $this->screeningQuestions() : $this->application_questions,
            $this->employer_id, $this->employer->user_id, $this->publicCompanyName(),
            $candidate->id, $candidate->name, $candidate->email,
            ...JobQualifications::criteria($this),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function ensureReadyForReview(): void
    {
        if ($this->feed_deadline?->lte(now()) || $this->feed_term_ends_at?->lte(now())) {
            throw ValidationException::withMessages(['job' => 'This feed position has expired.']);
        }

        if (! $this->acceptsOnSite()) {
            Validator::validate(['apply_url' => $this->apply_url], ['apply_url' => ['required', new PublicWebLink]]);
        }

        if (! $this->category->is_active || ! $this->category->department->is_active || ! $this->employmentType->is_active) {
            throw ValidationException::withMessages([
                'category' => 'The job requires a current category and employment type.',
            ]);
        }
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function views(): HasMany
    {
        return $this->hasMany(ListingView::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(JobOrder::class);
    }

    public function promotions(): HasManyThrough
    {
        return $this->hasManyThrough(JobPromotion::class, JobOrder::class);
    }

    public static function termDays(): int
    {
        return PlatformSetting::option('listing_days');
    }

    // Set the initial term before the shared listing validation runs.
    protected static function booting(): void
    {
        static::saving(function (self $listing): void {
            if ($listing->isDirty(['apply_url', 'link_type'])) {
                $listing->link_health = $listing->link_http_status = $listing->link_checked_at = null;
            }
            if ($listing->isDirty('confirmed_open_at')) {
                $listing->stale_reminded_at = null;
            }
            if ($listing->auto_renew && ($listing->employer_feed_id || ! in_array($listing->status, [ListingStatus::Published, ListingStatus::Pending], true))) {
                $listing->auto_renew = false;
            }
            if ($listing->submitted_at) {
                $listing->first_submitted_at ??= $listing->submitted_at;
            }
            if ($listing->status === ListingStatus::Published && $listing->isDirty('status')) {
                $listing->published_at ??= now();
                $listing->first_published_at ??= $listing->published_at;
                $listing->first_submitted_at ??= $listing->first_published_at;
                $listing->expires_at ??= $listing->published_at->addDays(self::termDays());
                if ($listing->employer_feed_id) {
                    $listing->feed_term_ends_at ??= $listing->expires_at;
                    $listing->expires_at = $listing->feed_term_ends_at->min($listing->feed_deadline);
                }
            }
        });
    }

    protected static function booted(): void
    {
        static::saving(function (self $listing): void {
            if (! $listing->deduplication_key || ($listing->exists && $listing->isDirty([
                'title', 'city', 'state_code', 'workplace', 'eligible_states', 'employer_id',
            ]))) {
                $company = $listing->employer()->value('name');
                if ($company) {
                    $listing->deduplication_key = JobIdentity::key($listing, $company);
                }
            }
        });

        // A new publication of a closed listing must not inherit paid placement.
        static::updated(function (self $listing): void {
            if ($listing->wasChanged('status') && $listing->getRawOriginal('status') === ListingStatus::Published->value) {
                // A renewal clears the old term. Preserve completed expirations for the health report.
                $expiry = $listing->getOriginal('expires_at');
                if ($expiry && $expiry->lte(now()) && parse_url((string) $listing->getRawOriginal('apply_url'), PHP_URL_HOST) !== 'carbizjobs.invalid') {
                    DB::table('expired_listing_terms')->insertOrIgnore(['listing_id' => $listing->id, 'expired_at' => $expiry]);
                }

                // Stop the comparison period here, even if the placement itself already ended.
                $listing->orders()->where('listing_published_at', $listing->getRawOriginal('published_at'))
                    ->where('listing_ends_at', '>', now())->update(['listing_ends_at' => now()]);
                JobPromotion::whereIn('job_order_id', $listing->orders()->select('id'))
                    ->whereNull('revoked_at')->where('ends_at', '>', now())->update(['revoked_at' => now()]);
            }
        });

        static::creating(function (self $listing): void {
            $listing->slug ??= Str::limit(Str::slug($listing->title), 200, '').'-'.Str::lower(Str::ulid());
        });
    }

    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('job_listings.status', ListingStatus::Published)
            ->where('published_at', '<=', now())
            ->where('expires_at', '>', now())
            ->whereHas('employer', fn (Builder $q) => $q->where('status', EmployerStatus::Active)
                ->whereHas('user', fn (Builder $owner) => $owner->where('status', UserStatus::Active)));
    }

    #[Scope]
    protected function publiclyAttributed(Builder $query): void
    {
        $query->visible()->where('is_confidential', false);
    }

    #[Scope]
    protected function discoverable(Builder $query): void
    {
        $query->visible()->withoutSamples();
    }

    #[Scope]
    protected function promoted(Builder $query, PromotionType $type): void
    {
        $query->whereHas('promotions', fn (Builder $q) => $q->active($type));
    }

    public function effectiveStatus(): ListingStatus
    {
        return $this->status === ListingStatus::Published && $this->expires_at?->lessThanOrEqualTo(now())
            ? ListingStatus::Expired : $this->status;
    }

    public function publicCompanyName(): string
    {
        return $this->is_confidential ? __('Confidential') : ($this->employer?->name ?? __('Unavailable'));
    }

    public function publicLogoPath(): ?string
    {
        return $this->is_confidential ? null : $this->employer?->logo_path;
    }
}
