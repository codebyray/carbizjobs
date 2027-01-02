<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\CandidateInterest;
use App\Models\ExternalJob;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Models\TradeSchool;
use App\Support\AutomotiveDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ListingEvents
{
    public const SOURCES = [
        'search' => 'Job search',
        'recommendations' => 'Recommendations',
        'company' => 'Company profiles',
        'widget' => 'Embedded job listings',
        'event' => 'Hiring events',
        'school' => 'Trade schools',
        'training' => 'Training and apprenticeship pages',
        'campaign' => 'Recruitment campaigns',
        'shared' => 'Shared jobs',
        ...EmployerDiscoveryTraffic::SOURCES,
        'alerts' => 'Email alerts',
        'saved' => 'Saved jobs & tracker',
        'comparison' => 'Job comparison',
        'related' => 'Related jobs',
        'direct' => 'Direct or unknown',
        'legacy' => 'Earlier activity',
    ];

    public static function source(Request $request, JobListing|ExternalJob $job): string
    {
        $source = $request->input('via');
        if (is_string($source) && isset(EmployerDiscoveryTraffic::SOURCES[$source])) {
            return $job instanceof JobListing && EmployerDiscoveryTraffic::eligible($request, $source, $job) ? $source : 'direct';
        }
        if ($source === 'school') {
            $id = $request->query('school');
            if (! ($job instanceof JobListing) || $job->is_confidential || ! is_string($id) || ! preg_match('/^[1-9][0-9]{0,17}$/D', $id)) {
                return 'direct';
            }
            // Both the visit recorder and the listing actions resolve the same link.
            $key = 'verified_school.'.$job->id;
            if (! $request->attributes->has($key)) {
                $school = TradeSchool::verified()->find($id);
                $eligible = $school && in_array($job->employer_id, $school->sourceIds(), true)
                    && $school->jobs()->publiclyAttributed()->forHiring()->whereKey($job)->exists();
                $request->attributes->set($key, $eligible ? $school->id : null);
            }

            return $request->attributes->get($key) === (int) $id ? 'school' : 'direct';
        }
        if ($source === 'training') {
            return $job instanceof JobListing && ! $job->previewOnly()
                && (isset(AutomotiveDetails::PROGRAMS[$job->program_type]) || $job->paid_training || $job->certification_reimbursement)
                ? 'training' : 'direct';
        }
        if ($source === 'campaign') {
            return $job instanceof JobListing && JobCampaignAttribution::resolve($request, $job) ? 'campaign' : 'direct';
        }
        if (in_array($source, ['shared', 'company', 'event'], true) && (! ($job instanceof JobListing) || $job->is_confidential)) {
            return 'direct';
        }
        if ($source === 'event' && ! HiringEvent::visible()->where('employer_id', $job->employer_id)
            ->whereHas('jobs', fn ($jobs) => $jobs->whereKey($job->id))->exists()) {
            return 'direct';
        }
        if ($source === 'widget' && (! ($job instanceof JobListing) || $job->is_confidential || ! $job->employer->job_widget_id)) {
            return 'direct';
        }
        if ($source === null && $request->routeIs('jobs.listing')) {
            // Only use the board path. Never store the referrer or search terms.
            $referrer = parse_url((string) $request->headers->get('referer'));
            if (($referrer['host'] ?? null) === $request->getHost() && (in_array($referrer['path'] ?? '/', ['/', '/jobs'], true)
                || Str::startsWith($referrer['path'] ?? '', ['/jobs/in/', '/jobs/department/', '/jobs/category/']))) {
                return 'search';
            }
        }

        return is_string($source) && $source !== 'legacy' && isset(self::SOURCES[$source]) ? $source : 'direct';
    }

    public static function applicationSource(Request $request, JobListing $job, bool $submitted = false): string
    {
        // Verified email receipts retain precedence, including their existing conversion tracking.
        $source = AlertAttribution::source($request, $job, $submitted);
        if ($source === 'direct' && JobCampaignAttribution::resolve($request, $job)) {
            return 'campaign';
        }
        $visit = $request->session()->get('job_origins.'.$job->id);
        if ($source === 'direct' && $visit && ! $job->is_confidential && $visit['published'] === $job->published_at->timestamp
            && $visit['at'] >= now()->subDays(7)->timestamp) {
            return $visit['source'];
        }

        return $source;
    }

    public static function submitted(Request $request, JobListing $job, ApplicationSubmission $submission): void
    {
        CandidateInterest::recordApplication($submission, $job);
        $source = self::applicationSource($request, $job, submitted: true);
        // Credit the verified placement visited, never a school supplied by the application form.
        $school = $source === 'school' ? $request->session()->get('job_origins.'.$job->id.'.school') : null;
        if ($school && ! TradeSchool::whereKey($school)->exists()) {
            $school = null;
        }
        self::record($job, 'apply_submit', $source, $school);
        $campaign = $source === 'campaign' ? JobCampaignAttribution::resolve($request, $job) : null;
        DB::table('application_origins')->insert([
            'application_submission_id' => $submission->id,
            'trade_school_id' => $school,
            'source' => $source,
            'job_campaign_id' => $campaign['id'] ?? null,
            'share_channel' => $campaign['channel'] ?? null,
            'created_at' => $submission->created_at,
        ]);
    }

    public static function visitor(): string
    {
        return session()->remember('job_visitor', fn () => (string) Str::uuid());
    }

    public static function record(JobListing|ExternalJob $job, string $event, string $source, ?int $school = null): void
    {
        $row = self::row($job, $event, $source);
        // Capture the badge at the time of the action, without retaining a candidate identifier.
        if ($job instanceof JobListing && in_array($event, ['view', 'save', 'click', 'apply_start', 'apply_submit'], true)
            && ! $job->is_confidential && ! $job->isSample() && auth()->user()?->can('candidate-portal')
            && ! auth()->user()->can('admin.access') && auth()->id() !== $job->employer->user_id) {
            $row['candidate_verified_business'] = $job->employer->currentVerification()->exists();
        }
        if ($source === 'school' && $job instanceof JobListing) {
            $row['trade_school_id'] = $school ?? request()->attributes->get('verified_school.'.$job->id);
        }
        DB::table($job instanceof ExternalJob ? 'external_job_events' : 'listing_events')->insertOrIgnore($row);
    }

    public static function impressions(Request $request, array $ids, string $source, bool $partner = false): void
    {
        $jobs = $partner
            ? ExternalJob::visible()->whereKey($ids)->get(['id'])
            : JobListing::visible()->whereKey($ids)->with('employer:id,user_id')
                ->get(['id', 'employer_id', 'is_confidential']);
        $rows = [];
        foreach ($jobs as $job) {
            if (! $partner && (($source === 'company' && $job->is_confidential)
                || (isset(EmployerDiscoveryTraffic::SOURCES[$source]) && ! EmployerDiscoveryTraffic::eligible($request, $source, $job)))) {
                continue;
            }
            if (ListingView::countable($request, $job)) {
                $rows[] = self::row($job, 'impression', $source);
            }
        }
        if ($rows) {
            DB::table($partner ? 'external_job_events' : 'listing_events')->insertOrIgnore($rows);
        }
    }

    private static function row(JobListing|ExternalJob $job, string $event, string $source): array
    {
        $at = now();
        $campaign = $source === 'campaign' && $job instanceof JobListing ? JobCampaignAttribution::resolve(request(), $job) : null;

        return [
            ...($campaign ? ['job_campaign_id' => $campaign['id'], 'share_channel' => $campaign['channel']] : []),
            ($job instanceof ExternalJob ? 'external_job_id' : 'job_listing_id') => $job->id,
            ...($job instanceof JobListing && in_array($event, ['apply_start', 'apply_submit'], true)
                ? ['has_screening' => $job->hasScreening()] : []),
            'event' => $event,
            'source' => $source,
            'visitor_id' => $event === 'save' ? null : self::visitor(),
            'created_at' => $at,
            'unique_day' => in_array($event, ['view', 'impression', 'apply_view', 'apply_start', 'apply_submit'], true) ? $at->toDateString() : null,
        ];
    }
}
