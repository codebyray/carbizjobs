<?php

namespace App\Http\Controllers;

use App\Services\SalaryInsights;
use App\Support\CareerPaths;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class CareerPathController
{
    public function __invoke(Request $request, ?string $department = null): Response
    {
        $guides = CareerPaths::guides();
        $query = '';
        $roles = $pay = [];
        $guide = null;
        $title = 'Automotive career paths';
        $description = 'Explore roles by department, see which skills to build and compare pay for your next move.';
        if ($department) {
            abort_unless(isset($guides[$department]), 404);
            $guide = $guides[$department];
            $title = 'Career paths in '.$guide['name'];
            $description = $guide['description'];
            foreach ($guides as $path) {
                $roles += $path['roles'];
            }
            $categories = collect($guide['roles'])->pluck('category.id')->unique()->values()->all();
            $pay = SalaryInsights::nationalRanges($categories);
        } else {
            $input = $request->query('q');
            $query = is_string($input) ? Str::squish(mb_substr($input, 0, 100)) : '';
            if ($query !== '') {
                $guides = CareerPaths::search($guides, $query);
            }
        }

        $canonical = route($department ? 'careers.show' : 'careers.index', $department ? [$department] : []);
        $indexable = ! $request->query() && (bool) $guides;
        $response = response()->view('career-paths', compact('guides', 'guide', 'department', 'roles', 'pay',
            'query', 'title', 'description', 'canonical', 'indexable'));
        if (! $indexable) {
            $response->header('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }
}
