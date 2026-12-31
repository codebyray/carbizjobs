<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\NoticeTopic;
use App\Services\NoticeCenter;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

#[Fillable(['job_listing_id', 'external_job_id', 'saved_job_id', 'status', 'applied_on', 'label', 'notes', 'follow_up_on', 'priority', 'private_company'])]
#[Hidden(['label', 'notes', 'private_company'])]
class JobApplication extends Model
{
    public const TIMEZONE = 'America/New_York';

    public const PRIORITIES = ['high' => 'High', 'normal' => 'Normal', 'low' => 'Low'];

    protected $attributes = ['status' => 'saved', 'priority' => 'normal'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'applied_on' => 'date',
            'follow_up_on' => 'date',
            'reminded_at' => 'datetime',
            'label' => 'encrypted',
            'notes' => 'encrypted',
            'private_company' => 'encrypted',
        ];
    }

    public static function target(JobListing|ExternalJob $job): array
    {
        return [$job instanceof JobListing ? 'job_listing_id' : 'external_job_id' => $job->id];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobListing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    public function externalJob(): BelongsTo
    {
        return $this->belongsTo(ExternalJob::class);
    }

    #[Scope]
    protected function withListing(Builder $query): void
    {
        $query->with([
            'jobListing' => fn ($jobs) => $jobs->visible()->with('employer'),
            'externalJob' => fn ($jobs) => $jobs->visible()->with('source'),
        ]);
    }

    public function listing(): JobListing|ExternalJob|null
    {
        return $this->job_listing_id ? $this->jobListing : $this->externalJob;
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNotIn('status', [ApplicationStatus::Rejected, ApplicationStatus::Archived]);
    }

    #[Scope]
    protected function due(Builder $query, string $day): void
    {
        $query->active()->whereNull('reminded_at')->whereDate('follow_up_on', '<=', $day);
    }

    public static function sendReminders(bool $preview): int
    {
        $local = now(self::TIMEZONE);
        $day = ($local->hour < 9 ? $local->subDay() : $local)->toDateString();
        $due = self::query()->due($day);
        if ($preview) {
            return $due->count();
        }

        $count = 0;
        $due->select('id')->eachById(function (self $row) use ($day, &$count) {
            DB::transaction(function () use ($day, $row, &$count) {
                $application = self::query()->due($day)->lockForUpdate()->find($row->id);
                if (! $application) {
                    return;
                }
                $date = $application->follow_up_on->toDateString();
                if (NoticeCenter::send($application->user, NoticeTopic::FollowUp,
                    'Application follow-up', 'You scheduled a follow-up for '.$application->follow_up_on->format('M j, Y').'. Open your tracker to review it.',
                    'candidate.applications.edit', ['id' => $application->id, 'date' => $date], 'follow-up-'.$application->id.'-'.$date)) {
                    $count++;
                }
                $application->timestamps = false;
                $application->reminded_at = now();
                $application->save();
            });
        });

        return $count;
    }
}
