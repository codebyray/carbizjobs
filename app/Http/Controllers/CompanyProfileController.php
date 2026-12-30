<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Rules\PublicWebLink;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class CompanyProfileController
{
    public function show(Request $request, string $slug): View
    {
        $company = Employer::withFoundingBadge()->where('profile_slug', $slug)->where('status', EmployerStatus::Active)->firstOrFail();

        return $this->profile($request, $company, false);
    }

    public function preview(Request $request, Employer $company): View
    {
        abort_unless($company->user_id === $request->user()->id, 403);

        return $this->profile($request, $company, true);
    }

    private function profile(Request $request, Employer $company, bool $preview): View
    {
        $page = $request->integer('page', 1);
        abort_if($page < 1 || $page > 100000, 404);

        $jobs = $company->publicOpenings()->with('employmentType')
            ->latest('published_at')->latest('id')->paginate(12, page: $page);
        abort_if($jobs->isEmpty() && (! $preview || $page > 1), 404);

        $canonical = $company->publicUrl().($page > 1 ? '?page='.$page : '');
        $indexable = ! $preview && $jobs->getCollection()->contains(fn ($job) => ! $job->isSample());
        $location = implode(', ', array_filter([$company->city, $company->state_code]));
        $title = $company->name.' careers'.($location ? ' in '.$location : '').($page > 1 ? ' · Page '.$page : '');
        $description = Str::limit(Str::squish('Explore jobs at '.$company->name.'. '.($company->description ?: 'See current openings and apply directly with the employer.')), 160);
        $benefits = Str::of($company->benefits ?? '')->split('/\R/')->map(fn ($line) => trim($line))->filter()->unique();
        $website = $company->website && Validator::make(['website' => $company->website], ['website' => [new PublicWebLink]])->passes()
            ? $company->website : null;

        return view('company', compact('company', 'jobs', 'preview', 'canonical', 'indexable', 'location', 'title', 'description', 'benefits', 'website'));
    }
}
