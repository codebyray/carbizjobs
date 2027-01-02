<?php

namespace App\Http\Controllers;

use App\Enums\Workplace;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\ListingView;
use App\Services\AutomotiveMatch;
use App\Services\EmployerTrust;
use App\Support\JobDirectory;
use App\Support\JobPosting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class JobPageController
{
    public function legacy(string $kind, int $id): RedirectResponse
    {
        $query = $kind === 'direct' ? JobListing::visible() : ExternalJob::visible();

        return redirect()->to($query->findOrFail($id)->publicUrl(), 301);
    }

    public function show(Request $request, string $slug, int $id, string $kind = 'direct'): View|RedirectResponse
    {
        $direct = $kind === 'direct';
        $query = $direct ? JobListing::visible()->with(['employer' => fn ($q) => $q->withFoundingBadge(), 'category.department', 'state']) : ExternalJob::visible()->with('source');
        if ($request->user()?->can(['candidate-portal', 'jobs.saved.view'])) {
            $query->withExists(['saves as is_saved' => fn ($q) => $q->where('user_id', $request->user()->id)]);
        }
        if ($direct && $request->user()?->can(['candidate-portal', 'applications.own.view'])) {
            $query->withExists(['submissions as has_applied' => fn ($q) => $q->where('user_id', $request->user()->id)]);
        }
        AutomotiveMatch::onBoard($request->user(), $query);
        $job = $query->with('employmentType')->findOrFail($id);
        if ($slug !== $job->publicSlug() || (string) $request->route('id') !== (string) $id) {
            return redirect()->to($job->publicUrl(), 301);
        }

        ListingView::record($request, $job);
        $indexable = $direct && ! $job->isSample();
        $company = $direct ? $job->publicCompanyName() : $job->company_name;
        $location = $job->workplace === Workplace::Remote ? 'Remote, US' : implode(', ', array_filter([$job->city, $job->state_code]));
        $title = $job->title.' · '.$company.' · '.$location;
        $description = Str::limit(Str::squish($title.'. '.($job->summary ?: $job->description)), 160);
        $posting = $indexable && config('app.public_indexing') ? JobPosting::forListing($job) : null;
        $related = $indexable ? JobListing::discoverable()->whereKeyNot($job->id)
            ->when($job->is_confidential, fn ($query) => $query->where('employer_id', '!=', $job->employer_id))
            ->where('job_category_id', $job->job_category_id)->with('employer')
            ->latest('published_at')->limit(3)->get() : collect();

        $links = $indexable ? JobDirectory::links($job) : [];

        $trust = $direct && ! $job->is_confidential ? EmployerTrust::forCompany($job->employer) : null;

        return view('candidate.job', compact('trust', 'links', 'job', 'kind', 'title', 'description', 'posting', 'indexable', 'related'));
    }
}
