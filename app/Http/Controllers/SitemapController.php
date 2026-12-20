<?php

namespace App\Http\Controllers;

use App\Models\JobListing;
use App\Support\JobDirectory;
use Illuminate\Http\Response;

final class SitemapController
{
    // Each listing contributes at most five URLs including its browse pages.
    private const PER_FILE = 2500;

    public function __invoke(?int $page = null): Response
    {
        $query = JobListing::discoverable();
        $pages = max(1, (int) ceil($query->count() / self::PER_FILE));
        $index = $page === null && $pages > 1;
        if ($index) {
            $urls = array_map(fn ($number) => route('sitemap.jobs', $number), range(1, $pages));
        } else {
            abort_if($page !== null && ($pages === 1 || $page > $pages), 404);
            $urls = $page === null || $page === 1 ? [route('home'), route('jobs.index')] : [];
            $jobs = $query->select(['id', 'title', 'workplace', 'city', 'state_code', 'job_category_id'])
                ->with(['state', 'category.department'])->orderBy('id')->forPage($page ?? 1, self::PER_FILE)->get();
            foreach ($jobs as $job) {
                $urls[] = $job->publicUrl();
                array_push($urls, ...array_keys(JobDirectory::links($job)));
            }
        }

        return response()->view('sitemap', ['urls' => array_unique($urls), 'index' => $index])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
