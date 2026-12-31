<?php

namespace App\Http\Controllers;

use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\TrainingDirectory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class TrainingDirectoryController
{
    public function __invoke(Request $request): Response
    {
        $input = function (string $key) use ($request): string {
            $value = $request->query($key);

            return is_string($value) ? Str::squish(mb_substr($value, 0, 100)) : '';
        };
        $page = $request->integer('page', 1);
        abort_if($page < 1 || $page > 100000, 404);
        $q = $input('q');
        $location = $input('location');
        $radius = in_array($input('radius'), array_map('strval', JobLocation::DISTANCES), true)
            ? $input('radius') : JobLocation::DEFAULT_MILES;
        $area = new JobLocation($location, $radius);
        $types = TrainingDirectory::TYPES;
        $type = $input('type');
        $specialty = $input('specialty');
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
