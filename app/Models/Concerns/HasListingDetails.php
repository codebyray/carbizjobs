<?php

namespace App\Models\Concerns;

use App\Enums\LinkType;
use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobClick;
use App\Models\JobListing;
use App\Models\SavedJob;
use App\Models\State;
use App\Models\ZipCode;
use App\Support\DemoEnvironment;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

trait HasListingDetails
{
    protected static function bootHasListingDetails(): void
    {
        static::saving(function (self $listing): void {
            // A demo uses Quick Apply at runtime. Keep its reserved URL so it stays identifiable and removable.
            $onSite = $listing instanceof JobListing && $listing->link_type === LinkType::OnSite;
            if ($onSite) {
                $listing->apply_url = null;
            }
            $remote = $listing->workplace === Workplace::Remote;
            Validator::make([...$listing->getAttributes(), 'eligible_states' => $listing->eligible_states], [
                'eligible_states' => [Rule::prohibitedIf(! $remote), 'nullable', 'array', 'list', 'min:1', 'max:51'],
                'eligible_states.*' => ['string', 'regex:/^[A-Z]{2}$/', 'distinct', 'exists:states,code'],
                'apply_url' => [$onSite ? 'nullable' : 'required', 'string', 'url:http,https', 'max:4096'],
                'state_code' => [Rule::requiredIf(! $remote || filled($listing->zip_code)), 'nullable', 'regex:/^[A-Z]{2}$/'],
                'zip_code' => ['nullable', 'regex:/^[0-9]{5}$/'],
                'pay_min_cents' => ['nullable', 'integer', 'min:0'],
                'pay_max_cents' => ['nullable', 'integer', 'min:'.($listing->pay_min_cents ?? 0)],
                'expires_at' => ['nullable', 'date', Rule::when(filled($listing->published_at), 'after:published_at')],
            ])->validate();
        });
    }

    public function payLabel(): string
    {
        $min = $this->pay_min_cents;
        $max = $this->pay_max_cents;
        $usd = fn ($value) => '$'.number_format($value / 100, $value % 100 ? 2 : 0);

        if ($min === null && $max === null) {
            return $this->pay_notes ?? '';
        }

        $range = match (true) {
            $min === null => 'Up to '.$usd($max),
            $max === null => 'From '.$usd($min),
            $min === $max => $usd($min),
            default => $usd($min).' – '.$usd($max),
        };

        return $range.match ($this->pay_basis) {
            PayBasis::Hourly => ' / hr',
            PayBasis::Annual => ' / yr',
            PayBasis::FlatRate => ' flat rate',
            PayBasis::Commission => ' commission',
            PayBasis::BasePlusCommission => ' + commission',
            default => '',
        };
    }

    public function publicSlug(): string
    {
        $place = $this->workplace === Workplace::Remote ? 'remote-us' : $this->city.' '.$this->state_code;
        $title = rtrim(Str::limit(Str::slug($this->title), 110, ''), '-');

        return Str::slug(($title ?: 'automotive-job').' '.$place);
    }

    public function publicUrl(?string $via = null): string
    {
        return route($this instanceof JobListing ? 'jobs.listing' : 'jobs.partner', [
            'slug' => $this->publicSlug(),
            'id' => $this->getKey(),
            ...($via && $this instanceof JobListing ? ['via' => $via] : []),
        ]);
    }

    #[Scope]
    protected function withoutSamples(Builder $query): void
    {
        $query->whereRaw("lower(coalesce(apply_url, '')) not like '%://carbizjobs.invalid/%'")
            ->whereRaw("lower(coalesce(apply_url, '')) not like '%://carbizjobs.invalid'");
    }

    #[Scope]
    protected function forHiring(Builder $query): void
    {
        if (! DemoEnvironment::enabled()) {
            $query->withoutSamples();
        }
    }

    public function previewOnly(): bool
    {
        return $this->isSample() && ! DemoEnvironment::enabled();
    }

    public function isSample(): bool
    {
        return strtolower((string) parse_url((string) $this->apply_url, PHP_URL_HOST)) === 'carbizjobs.invalid';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class, 'job_category_id');
    }

    public function employmentType(): BelongsTo
    {
        return $this->belongsTo(EmploymentType::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_code');
    }

    public function zipCode(): BelongsTo
    {
        return $this->belongsTo(ZipCode::class, 'zip_code');
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(JobClick::class);
    }

    public function saves(): HasMany
    {
        return $this->hasMany(SavedJob::class);
    }
}
