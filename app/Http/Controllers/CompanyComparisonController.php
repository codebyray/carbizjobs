<?php

namespace App\Http\Controllers;

use App\Services\CompanyComparison;
use App\Services\EmployerDiscoveryTraffic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CompanyComparisonController
{
    public function show(Request $request): Response
    {
        $ids = session('comparison.companies', []);
        $companies = CompanyComparison::companies($ids, details: true);
        if ($companies->count() !== count($ids)) {
            session()->put('comparison.companies', $companies->keys()->all());
            session()->now('notice', 'Unavailable employers were removed from your comparison.');
        }

        if ($companies->count() >= 2) {
            EmployerDiscoveryTraffic::shown($request, 'employer_compare', $companies);
        }

        return response()->view('company-comparison', [
            'companies' => $companies, 'groups' => CompanyComparison::groups($companies),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $input = $request->validate([
            'action' => 'required|string|in:add,remove,clear',
            'key' => ['exclude_if:action,clear', 'required', 'integer', 'regex:/^[1-9][0-9]{0,17}$/D'],
        ]);
        $action = $input['action'];
        $id = (int) ($input['key'] ?? 0);
        $ids = session('comparison.companies', []);
        $companies = CompanyComparison::companies(match ($action) {
            'clear' => [],
            'remove' => array_diff($ids, [$id]),
            'add' => array_unique([...$ids, $id]),
        });

        $error = false;
        if ($action === 'add' && ! $companies->has($id)) {
            $error = true;
            $message = 'This employer is no longer available.';
        } elseif ($companies->count() > CompanyComparison::LIMIT) {
            $companies->forget($id);
            $error = true;
            $message = 'Compare up to four employers. Remove one to add another.';
        } else {
            $message = match ($action) {
                'add' => 'Employer added to comparison.',
                'remove' => 'Employer removed from comparison.',
                'clear' => 'Employer comparison cleared.',
            };
        }
        session()->put('comparison.companies', $companies->keys()->all());

        if ($request->expectsJson()) {
            return response()->json(['items' => CompanyComparison::choices($companies), 'message' => $message, 'error' => $error], $error ? 422 : 200)
                ->header('Cache-Control', 'private, no-store');
        }

        return to_route('companies.compare')->with('notice', $message);
    }
}
