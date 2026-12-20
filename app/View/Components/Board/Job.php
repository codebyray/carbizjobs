<?php

namespace App\View\Components\Board;

use App\Enums\PayBasis;
use App\Enums\Workplace;
use App\Models\ExternalJob;
use App\Models\JobListing;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\View\Component;

class Job extends Component
{
    public function __construct(public JobListing|ExternalJob $job, public bool $featured = false, public bool $preview = false, public bool $standalone = false) {}

    private function pay(): string
    {
        $min = $this->job->pay_min_cents;
        $max = $this->job->pay_max_cents;
        $usd = fn ($value) => '$'.number_format($value / 100, $value % 100 ? 2 : 0);

        if ($min === null && $max === null) {
            return $this->job->pay_notes ?? '';
        }

        $range = match (true) {
            $min === null => 'Up to '.$usd($max),
            $max === null => 'From '.$usd($min),
            $min === $max => $usd($min),
            default => $usd($min).' – '.$usd($max),
        };

        return $range.match ($this->job->pay_basis) {
            PayBasis::Hourly => ' / hr',
            PayBasis::Annual => ' / yr',
            PayBasis::FlatRate => ' flat rate',
            PayBasis::Commission => ' commission',
            PayBasis::BasePlusCommission => ' + commission',
            default => '',
        };
    }

    public function render(): View
    {
        $job = $this->job;
        $direct = $job instanceof JobListing;
        $company = $direct ? $job->publicCompanyName() : $job->company_name;
        $logo = $direct && $job->publicLogoPath() ? $job->employer->logoUrl() : null;
        $demo = parse_url($job->apply_url, PHP_URL_HOST) === 'carbizjobs.invalid';
        $location = $job->workplace === Workplace::Remote
            ? 'Remote · '.implode(', ', $job->eligible_states ?: ['U.S.'])
            : implode(', ', array_filter([$job->city, $job->state_code]));

        return view(($this->preview || $this->standalone) ? 'components.employer.preview' : 'components.board.job', [
            'company' => $company,
            'initials' => Str::of($company)->explode(' ')->take(2)->map(fn ($word) => Str::substr($word, 0, 1))->implode(''),
            'logo' => $logo,
            'pay' => $this->pay(),
            'location' => $location,
            'kind' => $direct ? 'direct' : 'partner',
            'demo' => $demo,
            'workplace' => $job->workplace === Workplace::Onsite ? 'On-site' : ucfirst($job->workplace->value),
            'posted' => $job->published_at ? $job->published_at->shortAbsoluteDiffForHumans().' ago' : null,
        ]);
    }
}
