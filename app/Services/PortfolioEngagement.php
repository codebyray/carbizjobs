<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ListingView;
use App\Models\PipelineEntry;
use App\Models\PortfolioProject;
use App\Models\SavedCandidate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

final class PortfolioEngagement
{
    public static function eligible(Request $request, int $owner): bool
    {
        $viewer = $request->user();

        return $viewer?->id !== $owner && ! $viewer?->can('admin.access')
            && $request->header('DNT') !== '1' && $request->header('Sec-GPC') !== '1'
            && ListingView::humanRequest($request);
    }

    // Bind attribution to the page that actually rendered this version of the project.
    public static function endpoint(PortfolioProject $project, ?ApplicationSubmission $submission, ?int $card): string
    {
        $request = request();
        $profile = $request->routeIs('candidates.show');
        $context = match (true) {
            $profile => [],
            $submission !== null => ['submission' => $submission->id],
            $request->routeIs('employer.shortlists.record') => ['saved' => $request->route('id')],
            default => ['card' => $card],
        };

        return URL::temporarySignedRoute(
            $profile ? 'candidates.portfolio.activity' : 'employer.portfolio.activity',
            now()->addHour(), ['id' => $project->id, 'revision' => $project->revision] + $context,
            absolute: false
        );
    }

    public static function record(Request $request, int $id, int $revision): void
    {
        $project = PortfolioProject::where('revision', $revision)->find($id, ['id', 'user_id', 'before_photo', 'after_photo']);
        if (! $project || ! self::eligible($request, $project->user_id)) {
            return;
        }
        $viewer = $request->user();
        $approved = CandidateProfile::approvedEmployer($viewer);
        $profile = CandidateProfile::readableBy($viewer)->where('user_id', $project->user_id)->first(['id', 'user_id']);
        if (! $profile || ! PortfolioProject::onProfile($profile, $approved)->whereKey($id)->where('revision', $revision)->exists()) {
            return;
        }

        $source = 'profile';
        if ($request->routeIs('employer.portfolio.activity')) {
            if ($submission = $request->query('submission')) {
                $entry = ApplicationSubmission::readableByEmployer($viewer)->where('user_id', $project->user_id)->find($submission, ['id']);
                if (! $entry || ! $entry->portfolioProjects()->whereKey($id)->exists()) {
                    return;
                }
                $source = 'application';
            } else {
                $records = ($saved = $request->query('saved'))
                    ? SavedCandidate::accessibleTo($viewer)->whereKey($saved)
                    : PipelineEntry::forTeam($viewer)->whereKey($request->query('card'));
                if (! $records->where('candidate_profile_id', $profile->id)->exists()) {
                    return;
                }
                $source = 'record';
            }
        }

        $day = today('UTC')->toDateString();
        $identity = $viewer ? 'user:'.$viewer->id : 'guest:'.$request->session()->getId();
        $photo = $request->boolean('photo') && $project->photoIds();
        $row = [
            'portfolio_project_id' => $id, 'active_on' => $day,
            'viewer_key' => hash_hmac('sha256', "portfolio:$id:$day:$identity", config('app.key')),
            'source' => $source, 'employer' => $approved || $source !== 'profile', 'photo' => $photo,
        ];
        // First source wins. A later photo open upgrades the same daily view.
        DB::table('portfolio_activity_days')->upsert([$row], ['portfolio_project_id', 'active_on', 'viewer_key'],
            $photo ? ['photo'] : ['active_on']);
    }
}
