<?php

namespace App\Support;

use App\Enums\PayBasis;
use App\Models\JobListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

final class AutomotiveFilters
{
    public const MULTI = ['certifications', 'compensation', 'schedule', 'weekends', 'benefits', 'program'];

    public const FIELDS = ['experience', 'hours', 'campus', ...self::MULTI];

    public static function options(): array
    {
        $compensation = [];
        foreach (PayBasis::cases() as $basis) {
            $compensation[$basis->value] = ucfirst(str_replace('_', ' ', $basis->value));
        }

        return [
            'experience' => [
                0 => 'No experience required', 1 => 'Up to 1 year required', 2 => 'Up to 2 years required',
                3 => 'Up to 3 years required', 5 => 'Up to 5 years required', 10 => 'Up to 10 years required',
            ],
            'hours' => [
                1 => 'Guaranteed hours', 20 => '20+ guaranteed hours', 30 => '30+ guaranteed hours',
                35 => '35+ guaranteed hours', 40 => '40+ guaranteed hours',
            ],
            'certifications' => ['ase' => 'ASE required', 'manufacturer' => 'Manufacturer certification required'],
            'compensation' => $compensation,
            'schedule' => AutomotiveDetails::SCHEDULES,
            'weekends' => AutomotiveDetails::WEEKENDS,
            'program' => AutomotiveDetails::PROGRAMS,
            'benefits' => [
                'mentorship' => 'Mentorship',
                'paid_training' => 'Paid training', 'certification_reimbursement' => 'Certification reimbursement',
                'tool_allowance' => 'Tool allowance', 'uniform_allowance' => 'Uniform allowance',
                'sign_on_bonus' => 'Sign-on bonus', 'relocation_assistance' => 'Relocation assistance',
            ],
        ];
    }

    public static function apply(Builder $jobs, array $selected): void
    {
        if ($selected['compensation']) {
            $jobs->whereIn('pay_basis', array_keys($selected['compensation']));
        }

        // External sources report pay basis, but have no verified shop requirements or incentives.
        if (! ($jobs->getModel() instanceof JobListing)) {
            if (array_filter(Arr::except($selected, ['compensation']))) {
                $jobs->whereRaw('1 = 0');
            }

            return;
        }

        if (($years = array_key_first($selected['experience'])) !== null) {
            $jobs->where('experience_years', '<=', $years);
        }
        if ($hours = array_key_first($selected['hours'])) {
            $jobs->where('guaranteed_hours', '>=', $hours);
        }
        foreach (['program' => 'program_type', 'schedule' => 'work_schedule', 'weekends' => 'weekends'] as $field => $column) {
            if ($selected[$field]) {
                $jobs->whereIn($column, array_keys($selected[$field]));
            }
        }
        foreach (['ase' => 'ase_certifications', 'manufacturer' => 'manufacturer_certifications'] as $key => $column) {
            if (isset($selected['certifications'][$key])) {
                $jobs->whereJsonLength($column, '>', 0);
            }
        }
        foreach (array_keys($selected['benefits']) as $field) {
            $jobs->where($field, '>', 0);
        }
    }
}
