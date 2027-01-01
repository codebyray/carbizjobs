<?php

namespace App\Models;

use App\Models\Concerns\TargetsJob;
use App\Services\ListingEvents;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

#[Fillable(['user_id'])]
class SavedJob extends Model
{
    use TargetsJob;

    public $timestamps = false;

    public static function setForCandidate(string $kind, int $id, bool $save, ?string $source = null): void
    {
        Gate::authorize('candidate-portal');
        Gate::authorize('jobs.saved.view');
        Gate::authorize($save ? 'jobs.saved.create' : 'jobs.saved.delete');
        $model = match ($kind) {
            'direct' => JobListing::class, 'partner' => ExternalJob::class, default => abort(404),
        };
        if ($save) {
            DB::transaction(function () use ($model, $id, $source) {
                $job = $model::visible()->findOrFail($id);
                $bookmark = $job->saves()->firstOrCreate(['user_id' => auth()->id()]);
                if ($bookmark->wasRecentlyCreated && ListingView::countable(request(), $job)) {
                    ListingEvents::record($job, 'save', $source ?? ListingEvents::source(request(), $job));
                }
                if ($bookmark->wasRecentlyCreated && auth()->user()->can(['applications.own.view', 'applications.own.create'])) {
                    auth()->user()->applications()->firstOrCreate(JobApplication::target($job), ['saved_job_id' => $bookmark->id]);
                }
            });
        } else {
            auth()->user()->savedJobs()->where($kind === 'direct' ? 'job_listing_id' : 'external_job_id', $id)->delete();
        }
    }

    public static function notice(bool $saved): string
    {
        return $saved ? 'Job saved.' : 'Job removed from your saved list.';
    }

    public function listing(): JobListing|ExternalJob|null
    {
        return $this->job_listing_id ? $this->jobListing : $this->externalJob;
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
