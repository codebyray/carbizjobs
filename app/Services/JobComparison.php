<?php

namespace App\Services;

use App\Enums\Workplace;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Support\AutomotiveDetails;
use App\Support\JobLocation;
use Illuminate\Support\Collection;

final class JobComparison
{
    public const LIMIT = 3;

    public const SECTIONS = [
        'Pay and benefits' => ['Compensation', 'Pay notes', 'Guaranteed hours', 'Sign-on bonus', 'Tool allowance',
            'Uniform allowance', 'Paid training', 'Certification reimbursement', 'Relocation assistance', 'Benefits'],
        'Training and growth' => ['Training program', 'Program length', 'Mentorship', 'Advancement'],
        'Location and schedule' => ['Location', 'Distance', 'Workplace', 'Employment', 'Schedule', 'Weekends'],
        'Qualifications' => ['Experience', 'Required ASE certifications', 'Required manufacturer certifications',
            'Required skills', 'Required specialties', 'Required equipment experience',
            'Preferred ASE certifications', 'Preferred manufacturer certifications', 'Preferred skills',
            'Preferred specialties', 'Preferred equipment experience', 'Vehicle brands', 'Specialties'],
        'Employer and listing' => ['Company', 'Business type', 'Source', 'Posted', 'Closes'],
    ];

    // A direct job and a partner job can have the same numeric ID. Retain only typed IDs in the session.
    public static function listings(array $keys, bool $details = false): Collection
    {
        $found = [];
        foreach (['direct' => JobListing::class, 'partner' => ExternalJob::class] as $kind => $model) {
            $ids = [];
            foreach ($keys as $key) {
                if (str_starts_with($key, $kind.'-')) {
                    $ids[] = substr($key, strlen($kind) + 1);
                }
            }
            if (! $ids) {
                continue;
            }

            $query = $model::visible()->whereKey($ids);
            if ($details) {
                $user = auth()->user();
                $query->with(['employmentType', $kind === 'direct' ? 'employer' : 'source']);
                if ($user?->can(['candidate-portal', 'jobs.saved.view'])) {
                    $query->withExists(['saves as is_saved' => fn ($q) => $q->where('user_id', $user->id)]);
                }
                if ($kind === 'direct' && $user?->can(['candidate-portal', 'applications.own.view'])) {
                    $query->withExists(['submissions as has_applied' => fn ($q) => $q->where('user_id', $user->id)]);
                }
                AutomotiveMatch::onBoard($user, $query);
            } else {
                $query->select('id', 'title', 'city', 'state_code', 'workplace');
            }

            foreach ($query->get() as $job) {
                $found[$kind.'-'.$job->id] = $job;
            }
        }

        return collect(array_replace(array_fill_keys($keys, null), $found))->filter();
    }

    public static function choices(Collection $jobs): array
    {
        return $jobs->map(fn ($job, $key) => [
            'key' => $key, 'title' => $job->title, 'place' => self::place($job),
        ])->values()->all();
    }

    private static function place(JobListing|ExternalJob $job): string
    {
        return $job->workplace === Workplace::Remote ? 'Remote' : implode(', ', array_filter([$job->city, $job->state_code]));
    }

    public static function rows(Collection $jobs, JobLocation $area): array
    {
        $miles = $area->distancesFor($jobs->pluck('zip_code')->filter()->unique()->all());
        $columns = $jobs->map(function ($job) use ($miles) {
            $direct = $job instanceof JobListing;
            $remote = $job->workplace === Workplace::Remote;
            $distance = $miles[$job->zip_code] ?? null;
            $facts = $direct ? AutomotiveDetails::facts($job) : [];
            $basis = $job->pay_basis ? ucfirst(str_replace('_', ' ', $job->pay_basis->value)) : null;

            return [
                'Compensation' => ($job->pay_min_cents !== null || $job->pay_max_cents !== null) ? $job->payLabel() : $basis,
                'Pay notes' => $job->pay_notes,
                'Benefits' => $direct ? $job->benefits : null,
                'Location' => $remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : self::place($job),
                'Distance' => $remote ? 'Remote' : ($distance === null ? null : ($distance < 1 ? 'Under 1 mi' : number_format($distance, 1).' mi')),
                'Workplace' => $job->workplace === Workplace::Onsite ? 'On-site' : ucfirst($job->workplace->value),
                'Employment' => $job->employmentType->name,
                'Company' => $direct ? $job->publicCompanyName() : $job->company_name,
                'Business type' => $direct && ! $job->is_confidential ? $job->employer->business_type?->label() : null,
                'Source' => $direct ? 'Car Business Jobs' : ($job->source->attribution ?: $job->source->name),
                'Posted' => $job->published_at->format('M j, Y'),
                'Closes' => $direct ? $job->expires_at->format('M j, Y') : null,
            ] + $facts;
        });

        $groups = [];
        foreach (self::SECTIONS as $section => $fields) {
            foreach ($fields as $field) {
                $cells = $columns->map(fn ($column) => $column[$field] ?? null);
                if ($cells->contains(filled(...))) {
                    $groups[$section][$field] = $cells;
                }
            }
        }

        return $groups;
    }
}
