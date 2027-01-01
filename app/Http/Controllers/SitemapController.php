<?php

namespace App\Http\Controllers;

use App\Models\CandidateProfile;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\TradeSchool;
use App\Services\SalaryInsights;
use App\Support\CareerPaths;
use App\Support\JobDirectory;
use App\Support\PublicInformation;
use App\Support\RegionalJobs;
use Illuminate\Http\Response;

final class SitemapController
{
    // Each listing contributes at most twelve URLs including company and regional pages.
    private const PER_FILE = 2500;

    public function __invoke(?int $page = null): Response
    {
        abort_unless(config('app.public_indexing'), 404);

        $query = JobListing::discoverable();
        $profiles = CandidateProfile::visibleTo(null)->where('indexable', true);
        $events = HiringEvent::visible();
        $schools = TradeSchool::verified();
        $pages = max(1, (int) ceil(max($query->count(), $profiles->count(), $events->count(), $schools->count()) / self::PER_FILE));
        $index = $page === null && $pages > 1;
        if ($index) {
            $urls = array_map(fn ($number) => route('sitemap.jobs', $number), range(1, $pages));
        } else {
            abort_if($page !== null && ($pages === 1 || $page > $pages), 404);
            $urls = $page === null || $page === 1 ? [route('home'), route('jobs.index'), route('for-candidates'), route('employers'), route('pricing'), route('training.index'), route('apprenticeships.index')] : [];
            if ($page === null || $page === 1) {
                if ((clone $schools)->exists()) {
                    $urls[] = route('schools.index');
                }
                if ((clone $events)->exists()) {
                    $urls[] = route('events.index');
                }
                $guides = CareerPaths::guides();
                if ($guides) {
                    $urls[] = route('careers.index');
                    foreach (array_keys($guides) as $slug) {
                        $urls[] = route('careers.show', $slug);
                    }
                }
                if (SalaryInsights::availableRoles()->isNotEmpty()) {
                    $urls[] = route('salaries.index');
                }
                if (RegionalJobs::states()->count() >= 2) {
                    $urls[] = route('jobs.locations');
                }
                foreach (array_keys(config('information')) as $slug) {
                    if (! PublicInformation::isDraft($slug)) {
                        $urls[] = route('info.'.$slug);
                    }
                }
            }
            if (($page === null || $page === 1) && HelpArticle::published()->exists()) {
                $urls[] = route('help.index');
                foreach (HelpCategory::visible()->get(['slug']) as $category) {
                    $urls[] = $category->publicUrl();
                }
                foreach (HelpArticle::published()->orderBy('id')->get(['slug']) as $article) {
                    $urls[] = $article->publicUrl();
                }
            }
            if (($page === null || $page === 1) && (clone $query)->where('is_confidential', false)->exists()) {
                $urls[] = route('companies.index');
            }
            foreach ($schools->orderBy('id')->forPage($page ?? 1, self::PER_FILE)->get(['id', 'name']) as $school) {
                $urls[] = $school->publicUrl();
            }
            foreach ($events->orderBy('id')->forPage($page ?? 1, self::PER_FILE)->get(['id', 'slug']) as $event) {
                $urls[] = $event->publicUrl();
            }
            foreach ($profiles->orderBy('id')->forPage($page ?? 1, self::PER_FILE)->get(['handle']) as $profile) {
                $urls[] = $profile->url();
            }
            $jobs = $query->select(['id', 'title', 'workplace', 'city', 'state_code', 'job_category_id', 'employer_id', 'is_confidential'])
                ->with(['state', 'category.department', 'employer:id,profile_slug'])->orderBy('id')->forPage($page ?? 1, self::PER_FILE)->get();
            array_push($urls, ...RegionalJobs::sitemap($jobs));
            array_push($urls, ...SalaryInsights::sitemap($jobs));
            foreach ($jobs as $job) {
                $urls[] = $job->publicUrl();
                if (! $job->is_confidential) {
                    $urls[] = $job->employer->publicUrl();
                }
                array_push($urls, ...array_keys(JobDirectory::links($job, regional: false)));
            }
        }

        return response()->view('sitemap', ['urls' => array_unique($urls), 'index' => $index])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
