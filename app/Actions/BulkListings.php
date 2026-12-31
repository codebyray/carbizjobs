<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Jobs\CheckListingLink;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BulkListings
{
    public const LIMIT = 20;

    public const LABELS = [
        'submit' => 'Submit drafts', 'renew' => 'Renew expired jobs', 'confirm' => 'Confirm still hiring',
        'enable' => 'Enable auto-renewal', 'disable' => 'Disable auto-renewal',
        'check' => 'Check links', 'withdraw' => 'Withdraw from review', 'close' => 'Close listings',
    ];

    public const HELP = [
        'submit' => 'Submit the selected drafts. Approved companies may publish immediately if review is off.',
        'renew' => 'Start a new free term under the current review rules. Paid placements will not renew.',
        'confirm' => 'Confirm these positions are still open. Closing dates stay the same.',
        'enable' => 'Confirm you are hiring and request free renewals at expiration. Review rules apply. No paid upgrades will renew.',
        'disable' => 'Stop future renewal requests. Current terms and pending reviews stay in place.',
        'check' => 'Queue checks of the selected application links. Refresh this page for results.',
        'withdraw' => 'Return these submissions to drafts and turn off automatic renewal.',
        'close' => 'Remove these listings from the board. Automatic renewal and active promotions will end.',
    ];

    public static function options(JobListing $job, User $owner): array
    {
        if (! $owner->can('view', $job)) {
            return [];
        }
        $status = $job->effectiveStatus();
        $live = $status === ListingStatus::Published && $job->employer->status === EmployerStatus::Active && ! $job->previewOnly();
        $manage = $owner->can('jobs.own.update');
        $direct = ! $job->employer_feed_id;

        return array_keys(array_filter([
            'submit' => $owner->can('submit', $job),
            'renew' => ! $job->previewOnly() && $owner->can('renew', $job),
            'confirm' => $direct && $live && $manage,
            'enable' => $direct && $live && $manage && ! $job->auto_renew && $owner->can('jobs.own.submit')
                && PlatformSetting::option('posting') && $job->link_health !== 'broken',
            'disable' => $direct && $manage && $job->auto_renew,
            'check' => $live && $manage && ! $job->acceptsOnSite(),
            'withdraw' => $direct && $status === ListingStatus::Pending && $owner->can('unpublish', $job),
            'close' => $direct && $status === ListingStatus::Published && $owner->can('unpublish', $job),
        ]));
    }

    public static function version(JobListing $job): string
    {
        // Exclude dashboard aggregates and routine monitoring timestamps.
        $fields = [...$job->getFillable(), 'id', 'employer_id', 'employer_feed_id', 'status', 'submitted_at',
            'published_at', 'expires_at', 'confirmed_open_at', 'auto_renew', 'link_health', 'updated_at'];

        return hash('sha256', serialize([Arr::only($job->getRawOriginal(), $fields), $job->employer->status,
            $job->effectiveStatus(), PlatformSetting::option('review_jobs'), PlatformSetting::option('review_renewals'), JobListing::termDays()]));
    }

    public function handle(Request $request): string
    {
        $data = $request->validate([
            'operation' => ['required', 'string', Rule::in(array_keys(self::LABELS))],
            'picked' => ['required', 'array', 'list', 'min:1', 'max:'.self::LIMIT],
            'picked.*' => 'required|integer|min:1|distinct',
            'versions' => ['required', 'array', 'max:'.self::LIMIT],
            'versions.*' => 'required|string|size:64',
        ]);
        $ids = $data['picked'];
        $op = $data['operation'];
        $owner = $request->user();
        $published = DB::transaction(function () use ($ids, $op, $owner, $data) {
            $companies = $owner->employers()->whereIn('id', JobListing::whereKey($ids)->select('employer_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $jobs = JobListing::whereIn('employer_id', $companies->keys())->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($jobs->count() === count($ids), 404);
            foreach ($jobs as $job) {
                $job->setRelation('employer', $companies->get($job->employer_id));
                if (self::version($job) !== ($data['versions'][$job->id] ?? null)) {
                    throw ValidationException::withMessages(['picked' => 'A listing changed. Nothing was updated. Refresh and check the selection.']);
                }
                abort_unless(in_array($op, self::options($job, $owner), true), 403);
            }

            $published = 0;
            foreach ($jobs as $job) {
                if ($op === 'submit' || $op === 'renew') {
                    $published += (int) ListingWorkflow::submit($job, $op);
                } elseif ($op === 'close' || $op === 'withdraw') {
                    ListingWorkflow::unpublish($job);
                } elseif ($op !== 'check') {
                    if ($op !== 'disable') {
                        $job->confirmed_open_at = now();
                    }
                    if ($op !== 'confirm') {
                        $job->auto_renew = $op === 'enable';
                    }
                    $job->saveOrFail();
                }
            }

            return $published;
        }, 3);

        if ($op === 'check') {
            foreach ($ids as $id) {
                CheckListingLink::dispatch((int) $id);
            }
        }
        $count = count($ids);
        $label = $count.' '.Str::plural('listing', $count);

        return match ($op) {
            'submit', 'renew' => $published === $count ? "$label published." : ($published ? "$published published · ".($count - $published).' in review.' : "$label submitted for review."),
            'withdraw' => "$label returned to drafts.",
            'close' => "$label closed.",
            'enable' => "Auto-renewal enabled for $label.",
            'disable' => "Auto-renewal disabled for $label.",
            'confirm' => "$label confirmed open.",
            'check' => "Link check requested for $label. Refresh to see results.",
        };
    }
}
