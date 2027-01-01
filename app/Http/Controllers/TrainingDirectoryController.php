<?php

namespace App\Http\Controllers;

use App\Support\AutomotiveDetails;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\TrainingDirectory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class TrainingDirectoryController
{
    public function apprenticeships(Request $request): Response
    {
        $page = $request->integer('page', 1);
        abort_if($page < 1 || $page > 100000, 404);
        $q = $this->input($request, 'q');
        $location = $this->input($request, 'location');
        $radius = JobLocation::jobRadius($this->input($request, 'radius'));
        $area = new JobLocation($location, $radius);
        $program = $this->input($request, 'program');
        abort_if($program !== '' && ! isset(AutomotiveDetails::PROGRAMS[$program]), 404);

        $filters = array_filter(compact('q', 'location', 'program'), fn ($value) => $value !== '');
        if ($location !== '') {
            $filters['radius'] = $radius;
        }
        if ($this->input($request, 'experience') === '0') {
            $filters['experience'] = '0';
        }
        $benefits = ['paid_training', 'mentorship', 'tool_allowance', 'certification_reimbursement'];
        $selected = array_intersect($benefits, explode(',', $this->input($request, 'benefits')));
        if ($selected) {
            $filters['benefits'] = implode(',', $selected);
        }
        $facets = new JobFacets($filters);
        $directory = new TrainingDirectory($area, $facets, $q, '');
        $jobs = $directory->openings($page, 12)->appends($filters);
        abort_if($page > 1 && $jobs->isEmpty(), 404);

        $beginner = isset($filters['experience']);
        $toggles = [[$facets->options['experience'][0], $beginner, ['experience' => $beginner ? null : '0']]];
        foreach ($benefits as $key) {
            $active = in_array($key, $selected, true);
            $next = $active ? array_diff($selected, [$key]) : [...$selected, $key];
            $toggles[] = [$facets->options['benefits'][$key], $active, ['benefits' => $next ? implode(',', $next) : null]];
        }
        $indexable = ! $request->query();

        return response()->view('apprenticeships', compact('q', 'location', 'radius', 'area', 'program', 'filters',
            'jobs', 'toggles', 'indexable'), 200, $indexable ? [] : ['X-Robots-Tag' => 'noindex, follow']);
    }

    private function input(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? Str::squish(mb_substr($value, 0, 100)) : '';
    }

    public function __invoke(Request $request): Response
    {
        $page = $request->integer('page', 1);
        abort_if($page < 1 || $page > 100000, 404);
        $q = $this->input($request, 'q');
        $location = $this->input($request, 'location');
        $radius = $this->input($request, 'radius');
        if (! in_array($radius, array_map('strval', JobLocation::DISTANCES), true)) {
            $radius = JobLocation::DEFAULT_MILES;
        }
        $area = new JobLocation($location, $radius);
        $types = TrainingDirectory::TYPES;
        $type = $this->input($request, 'type');
        $specialty = $this->input($request, 'specialty');
        $facets = new JobFacets(['category' => $specialty]);
        $specialties = $facets->options['category'];
        abort_if(($type !== '' && ! isset($types[$type])) || ($specialty !== '' && ! isset($specialties[$specialty])), 404);

        $filters = array_filter(compact('q', 'location', 'specialty', 'type'), fn ($value) => $value !== '');
        if ($location !== '') {
            $filters['radius'] = $radius;
        }
        $directory = new TrainingDirectory($area, $facets, $q, $type);
        $jobs = $directory->openings($page)?->appends($filters);
        abort_if($page > 1 && (! $jobs || $jobs->isEmpty()), 404);
        $programs = $directory->programs();
        $indexable = ! $request->query();
        $response = response()->view('training', compact('q', 'location', 'radius', 'area', 'types', 'type',
            'specialties', 'specialty', 'filters', 'jobs', 'programs', 'indexable'));
        if (! $indexable) {
            $response->header('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }
}
