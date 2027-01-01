<?php

namespace App\Support;

use App\Models\SchoolProgram;
use App\Models\TradeSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class CampusJobs
{
    private function __construct(public TradeSchool $school, public ?SchoolProgram $program) {}

    public static function resolve(string $key): ?self
    {
        if (! preg_match('/^(school|program)-([1-9][0-9]{0,17})$/D', $key, $parts)) {
            return null;
        }
        $program = $parts[1] === 'program' ? SchoolProgram::find($parts[2]) : null;
        if ($parts[1] === 'program' && ! $program) {
            return null;
        }
        $school = TradeSchool::verified()->find($program?->trade_school_id ?? $parts[2]);

        return $school ? new self($school, $program) : null;
    }

    public function label(): string
    {
        return $this->school->name.($this->program ? ' · '.$this->program->name : '');
    }

    public static function options(): array
    {
        $options = [];
        foreach (TradeSchool::verified()->with('programs:id,trade_school_id,name')->orderBy('name')->get(['id', 'name']) as $school) {
            $options['school-'.$school->id] = $school->name.' · All programs';
            foreach ($school->programs as $program) {
                $options['program-'.$program->id] = $school->name.' · '.$program->name;
            }
        }

        return $options;
    }

    // Match the public school page at read time, including current partner eligibility.
    public function apply(Builder $jobs): void
    {
        $jobs->where('is_confidential', false)->forHiring()->whereExists(
            DB::table('school_job_listings')->selectRaw('1')->where('trade_school_id', $this->school->id)
                ->whereColumn('job_listing_id', 'job_listings.id')
                ->whereColumn('school_job_listings.employer_id', 'job_listings.employer_id')
                ->whereIn('school_job_listings.employer_id', $this->school->sourceIds())
                ->when($this->program, fn ($query, $program) => $query->where('school_program_id', $program->id))
        );
    }
}
