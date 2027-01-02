<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use App\Enums\UserStatus;
use App\Services\HiringFeedback;
use App\Services\HiringReviewSafety;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EmployerReputation extends Model
{
    public const MINIMUM = 10;

    public $timestamps = false;

    protected $hidden = ['previous_scores', 'totals', 'pending', 'version', 'pending_themes', 'published_themes', 'response_draft', 'response_pending', 'response_version'];

    protected function casts(): array
    {
        return [
            'previous_scores' => 'array', 'totals' => 'array', 'pending' => 'array', 'published' => 'array', 'on_hold' => 'boolean',
            'pending_themes' => 'array', 'published_themes' => 'array',
            'response_draft' => 'encrypted:array', 'response_pending' => 'boolean', 'published_response' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    #[Scope]
    protected function current(Builder $query): void
    {
        $query->join('employers', 'employers.id', '=', 'employer_reputations.employer_id')
            ->whereColumn('employers.user_id', 'employer_reputations.owner_id')
            ->whereColumn('employers.name', 'employer_reputations.business_name')
            ->whereIn('owner_id', User::where('status', UserStatus::Active)->select('id'))
            ->whereNull('employers.deleted_at')->where('employers.status', EmployerStatus::Active);
    }

    #[Scope]
    protected function publiclyRated(Builder $query): void
    {
        $query->current()->where('on_hold', false)->whereNotNull('published');
    }

    // Use the same approved snapshot on the directory and career page. Never load raw totals there.
    public static function publishedFor(array $companies): array
    {
        if (! $companies) {
            return [];
        }

        return self::query()->publiclyRated()->whereIn('employer_id', $companies)
            ->get(['employer_id', 'published', 'published_response'])
            ->mapWithKeys(fn (self $profile) => [$profile->employer_id => $profile->summary()])->all();
    }

    // Optional categories may go several publications without a new group of ratings.
    public function publishSummary(array $summary): void
    {
        $previous = $this->previous_scores ?? [];
        foreach ($summary['categories'] as $key => $score) {
            $old = $this->published['categories'][$key] ?? null;
            if ($old && $old['count'] < $score['count']) {
                $previous[$key] = $old;
            }
        }
        $this->previous_scores = $previous;
        $this->published = $summary;
    }

    public function improvements(): HasMany
    {
        return $this->hasMany(ReputationImprovement::class);
    }

    public function snapshotKey(): string
    {
        return $this->id.'-'.$this->published['categories']['overall']['count'];
    }

    public function summary(): array
    {
        return $this->published + ['response' => $this->published_response];
    }

    // Pending rating batches must not change the owner-facing form token.
    public function responseToken(): string
    {
        return $this->id.'-'.($this->response_version ?? 'initial');
    }

    public function saveDecision(): void
    {
        $this->version = Str::uuid()->toString();
        $this->response_version = Str::uuid()->toString();
        $this->saveOrFail();
    }

    private static function token(int $company, User $candidate, string $key): string
    {
        return hash_hmac('sha256', "company-rating:$company:$candidate->id", $key);
    }

    public static function participated(int $company, User $candidate): bool
    {
        $keys = [config('app.key'), ...config('app.previous_keys', [])];

        return DB::table('reputation_participants')->where('employer_id', $company)
            ->whereIn('token', array_map(fn ($key) => self::token($company, $candidate, $key), $keys))->exists();
    }

    // Called only inside the feedback transaction under candidate and listing/company locks.
    public static function contribute(int $companyId, User $candidate, array $data): void
    {
        $company = Employer::lockForUpdate()->findOrFail($companyId);
        if (self::participated($companyId, $candidate)) {
            return;
        }

        DB::table('reputation_participants')->insert([
            'employer_id' => $companyId, 'token' => self::token($companyId, $candidate, config('app.key')),
        ]);
        $profile = self::where('employer_id', $companyId)->where('owner_id', $company->user_id)
            ->where('business_name', $company->name)->lockForUpdate()->first();
        if (! $profile) {
            $profile = (new self)->forceFill([
                'employer_id' => $companyId, 'owner_id' => $company->user_id,
                'business_name' => $company->name, 'version' => Str::uuid()->toString(),
            ]);
        }

        $profile->addRatings($data);
        $profile->saveOrFail();
    }

    private function addRatings(array $data): void
    {
        $month = now('UTC')->format('Y-m');
        $totals = $this->totals ?? ['distribution' => array_fill(1, 5, 0), 'categories' => [], 'history' => []];
        $totals['distribution'][(int) $data['overall']]++;
        $totals['start'] ??= $month;
        $totals['sum'] = ($totals['sum'] ?? 0) + (int) $data['overall'];

        // A single new answer must never change a visible average. Optional categories
        // reach their own thresholds independently of overall participation.
        foreach (array_keys(HiringFeedback::RATINGS) as $key) {
            if (! isset($data[$key]) || $data[$key] === 'unknown') {
                continue;
            }
            $score = $totals['scores'][$key] ?? ['sum' => 0, 'count' => 0];
            $score['count']++;
            $score['sum'] += (int) $data[$key];
            $totals['scores'][$key] = $score;
            if ($score['count'] % self::MINIMUM === 0) {
                $totals['categories'][$key] = ['count' => $score['count'], 'average' => round($score['sum'] / $score['count'], 1)];
            }
        }

        if ($data['share_themes'] ?? false) {
            foreach (array_unique($data['improvements'] ?? []) as $topic) {
                $totals['themes'][$topic] = ($totals['themes'][$topic] ?? 0) + 1;
            }
        }

        HiringReviewSafety::assessBatch($totals, (int) $data['overall'], self::MINIMUM);
        $count = $totals['scores']['overall']['count'];
        if ($count % self::MINIMUM === 0) {
            $totals['history'][] = [
                'from' => $totals['start'], 'to' => $month,
                'average' => round($totals['sum'] / self::MINIMUM, 1),
            ];
            $totals['history'] = array_slice($totals['history'], -6);
            unset($totals['start'], $totals['sum']);
            // Keep themes separate from the public snapshot. Never expose counts or small groups.
            $this->pending_themes = array_keys(array_filter($totals['themes'] ?? [], fn ($n) => $n >= self::MINIMUM));
            $this->pending = [
                'categories' => $totals['categories'], 'distribution' => $totals['distribution'],
                'history' => $totals['history'],
            ];
            $warnings = HiringReviewSafety::warnings($totals['signals'] ?? [], $this->published, $this->pending);
            if ($warnings) {
                $this->pending = $this->pending + ['warnings' => $warnings];
            }
            $this->version = Str::uuid()->toString();
        }
        $this->totals = $totals;
    }
}
