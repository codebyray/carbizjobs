<?php

namespace App\Http\Controllers;

use App\Enums\Workplace;
use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\EmployerReputation;
use App\Models\GeneralApplication;
use App\Models\HiringEvent;
use App\Rules\PublicWebLink;
use App\Services\CareerMedia;
use App\Services\DistributionTraffic;
use App\Services\EmployerDiscoveryTraffic;
use App\Services\EmployerTrust;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CompanyProfileController
{
    public function show(Request $request, string $slug): View
    {
        $company = Employer::publicCareers()->withFoundingBadge()->where('profile_slug', $slug)->firstOrFail();

        return $this->profile($request, $company, false);
    }

    public function photo(string $slug, string $photo): StreamedResponse
    {
        $company = Employer::publicCareers()->where('profile_slug', $slug)->firstOrFail();
        abort_unless(CareerMedia::allowed($company), 404);

        return CareerMedia::photo($company, $photo);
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

        $places = $company->publicOpenings()->distinct()->get(['city', 'state_code', 'workplace'])
            ->keyBy(fn ($job) => $job->workplace === Workplace::Remote ? 'Remote' : $job->city.', '.$job->state_code)
            ->sortKeys();
        $place = $request->query('place');
        abort_if($place !== null && (! is_string($place) || ! $places->has($place)), 404);
        $jobs = $company->publicOpenings()->with('employmentType')
            ->when($place, function ($query) use ($places, $place) {
                $site = $places[$place];
                if ($site->workplace === Workplace::Remote) {
                    return $query->where('workplace', Workplace::Remote);
                }

                return $query->where('workplace', '!=', Workplace::Remote)
                    ->where('city', $site->city)->where('state_code', $site->state_code);
            })
            ->latest('published_at')->latest('id')->paginate(12, page: $page)->appends(['place' => $place]);
        abort_if($jobs->isEmpty() && ($page > 1 || (! $preview && ! $company->keep_careers_live)), 404);

        $media = ($company->career_photos || $company->career_video) && CareerMedia::allowed($company);
        $photos = $media ? ($company->career_photos ?? []) : [];
        foreach ($photos as $index => $photo) {
            $photos[$index]['url'] = $preview ? route('employer.companies.photo', [$company, $photo['id']])
                : route('companies.photo', [$company->profile_slug, $photo['id']]);
        }
        $video = $media ? CareerMedia::embed($company->career_video) : null;

        $canonical = $company->publicUrl().(! $place && $page > 1 ? '?page='.$page : '');
        $indexable = ! $preview && ! $place && $jobs->getCollection()->contains(fn ($job) => ! $job->isSample());
        $location = implode(', ', array_filter([$company->city, $company->state_code]));
        $title = $company->name.' careers'.($location ? ' in '.$location : '').($page > 1 ? ' · Page '.$page : '');
        $description = Str::limit(Str::squish('Explore jobs at '.$company->name.'. '.($company->description ?: 'See current openings and apply directly with the employer.')), 160);
        $benefits = Str::of($company->benefits ?? '')->split('/\R/')->map(fn ($line) => trim($line))->filter()->unique();
        $website = $company->website && Validator::make(['website' => $company->website], ['website' => [new PublicWebLink]])->passes()
            ? $company->website : null;

        $canApply = ! $preview && $company->accept_general_applications
            && (! $request->user() || $request->user()->can(['candidate-portal', 'applications.own.view', 'applications.own.create']))
            && GeneralApplication::accepting($request->user())->whereKey($company)->exists();

        if (! $preview) {
            DistributionTraffic::career($request, $company);
            EmployerDiscoveryTraffic::profile($request, $company);
        }

        $events = HiringEvent::visible()->withCount('confirmed')->where('employer_id', $company->id)->orderBy('starts_at')->orderBy('id')->get();

        $trust = EmployerTrust::forCompany($company);

        $reputation = EmployerReputation::publishedFor([$company->id])[$company->id] ?? null;

        $faqs = EmployerFaq::publishedFor($company)->latest('published_at')->latest('id')->get();
        $canVote = ! $preview && $request->user()?->id !== $company->user_id;
        $votes = $canVote && $faqs->isNotEmpty() ? EmployerFaq::readerVotes($request, $faqs) : collect();

        return view('company', compact('faqs', 'canVote', 'votes', 'trust', 'reputation', 'events', 'canApply', 'company', 'jobs', 'places', 'place', 'photos', 'video', 'preview', 'canonical', 'indexable', 'location', 'title', 'description', 'benefits', 'website'));
    }
}
