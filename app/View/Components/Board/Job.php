<?php

namespace App\View\Components\Board;

use App\Enums\Workplace;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Services\EmployerTrust;
use App\Services\ListingEvents;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\View\Component;

class Job extends Component
{
    public function __construct(public JobListing|ExternalJob $job, public bool $featured = false, public bool $preview = false, public bool $standalone = false, public ?EmployerTrust $trust = null) {}

    public function render(): View
    {
        $job = $this->job;
        $direct = $job instanceof JobListing;
        $company = $direct ? $job->publicCompanyName() : $job->company_name;
        $logo = $direct && $job->publicLogoPath() ? $job->employer->logoUrl() : null;
        $demo = $job->previewOnly();
        $location = $job->workplace === Workplace::Remote
            ? 'Remote · '.implode(', ', $job->eligible_states ?: ['U.S.'])
            : implode(', ', array_filter([$job->city, $job->state_code]));

        return view(match (true) {
            $this->standalone => 'components.board.listing',
            $this->preview => 'components.employer.preview',
            default => 'components.board.job',
        }, [
            'fit' => $this->preview ? null : $job->automotive_match ?? null,
            'company' => $company,
            'companyUrl' => $direct && ! $job->is_confidential && ! $this->preview ? $job->employer->publicUrl() : null,
            'initials' => Str::of($company)->explode(' ')->take(2)->map(fn ($word) => Str::substr($word, 0, 1))->implode(''),
            'logo' => $logo,
            'pay' => $job->payLabel(),
            'location' => $location,
            'kind' => $direct ? 'direct' : 'partner',
            'via' => $this->standalone ? ListingEvents::source(request(), $job) : 'search',
            'demo' => $demo,
            'saveLabel' => ($job->is_saved ?? false) ? 'Remove saved job' : 'Save job',
            'workplace' => $job->workplace === Workplace::Onsite ? 'On-site' : ucfirst($job->workplace->value),
            'posted' => $job->published_at ? $job->published_at->shortAbsoluteDiffForHumans().' ago' : null,
        ]);
    }
}
