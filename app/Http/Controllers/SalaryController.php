<?php

namespace App\Http\Controllers;

use App\Models\JobCategory;
use App\Models\State;
use App\Services\SalaryInsights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class SalaryController
{
    public function __invoke(Request $request, ?string $role = null, ?string $state = null, ?string $city = null): Response|RedirectResponse
    {
        $roles = JobCategory::where('is_active', true)
            ->whereHas('department', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->get(['id', 'name', 'slug'])->keyBy('slug');
        $states = State::orderBy('name')->get()->keyBy(fn ($s) => Str::slug($s->name));

        if (! $role && $request->has('role')) {
            $input = $request->validate([
                'role' => ['required', 'string', 'regex:/^[a-z0-9-]+$/D'],
                'state' => ['nullable', 'string', 'regex:/^[a-z0-9-]+$/D'],
            ]);
            abort_unless(isset($roles[$input['role']]) && (! isset($input['state']) || isset($states[$input['state']])), 404);

            return to_route('salaries.show', $input);
        }

        $canonical = route($role ? 'salaries.show' : 'salaries.index', $request->route()->parameters());
        $title = 'Automotive salary guide';
        $place = 'United States';
        $local = $ranges = $filters = $available = $crumbs = [];
        $national = null;
        if (! $role) {
            $available = SalaryInsights::availableRoles()->flip()->all();
            $indexable = (bool) $available;
        } else {
            abort_unless(isset($roles[$role]) && (! $state || isset($states[$state])), 404);
            $markets = SalaryInsights::markets($roles[$role]->id);
            $area = $state ? $states[$state]->code : 'US';
            $filters = ['category' => $role, 'type' => 'full-time'];
            $crumbs[route('salaries.index')] = 'Salary guide';
            if ($state) {
                $place = $states[$state]->name;
                $crumbs[route('salaries.show', $role)] = $roles[$role]->name;
                $filters['states'] = $area;
                if ($city !== null) {
                    $crumbs[route('salaries.show', [$role, $state])] = $place;
                    $area .= '/'.$city;
                    abort_unless(isset($markets[$area]), 404);
                    $place = $markets[$area]['label'].', '.$states[$state]->code;
                    $filters += ['location' => $place, 'radius' => '0'];
                }
            }

            $title = $roles[$role]->name.' pay'.($state ? ' in '.$place : ' in the US');
            $ranges = $markets[$area]['ranges'] ?? [];
            $indexable = (bool) $ranges;
            if ($state && isset($markets['US'])) {
                $national = route('salaries.show', $role);
            }
            if (! $state) {
                foreach ($states as $slug => $region) {
                    if (isset($markets[$region->code])) {
                        $local[route('salaries.show', [$role, $slug])] = $region->name;
                    }
                }
            } elseif ($city === null) {
                foreach ($markets as $key => $market) {
                    if (str_starts_with($key, $area.'/')) {
                        $local[route('salaries.show', [$role, $state, Str::after($key, '/')])] = $market['label'];
                    }
                }
                asort($local);
            }
        }

        $indexable = $indexable && ! $request->query();
        $response = response()->view('salaries', compact('role', 'state', 'roles', 'states', 'title', 'place',
            'canonical', 'indexable', 'available', 'ranges', 'filters', 'local', 'crumbs', 'national'));
        if (! $indexable) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }
}
