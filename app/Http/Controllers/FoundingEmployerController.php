<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\FoundingEmployer;
use App\Services\FoundingProgram;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class FoundingEmployerController
{
    public function apply(Request $request, int $company, FoundingProgram $program): RedirectResponse
    {
        $page = $request->integer('page');
        $companies = route('employer.companies.index', $page > 1 ? ['page' => $page] : []);

        try {
            $program->apply($request->user(), $company);
        } catch (ValidationException $error) {
            throw $error->redirectTo($companies);
        }

        return redirect()->to($companies)->with('notice', 'Application submitted for review.');
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:150',
            'company' => 'nullable|integer|min:1',
            'status' => 'nullable|string|in:pending,active,declined,revoked,eligible',
        ]);
        $status = $filters['status'] ?? null;
        $companies = Employer::query()
            ->with('foundingMembership.grant')
            ->withExists([
                'openBilling', 'planGrants as has_grant' => fn ($q) => $q->current(),
                'foundingMembership as awaiting_review' => fn ($q) => $q->where('status', 'pending'),
                'user as eligible_owner' => fn ($q) => $q->activePortalMember('employer', 'company.own.view'),
            ])
            ->when($filters['company'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->whereLike('name', "%$term%"))
            ->when($status === 'eligible', fn ($q) => $q->where('status', EmployerStatus::Active)
                ->whereHas('user', fn ($owner) => $owner->activePortalMember('employer', 'company.own.view'))
                ->doesntHave('foundingMembership')->doesntHave('openBilling')->whereDoesntHave('planGrants', fn ($grant) => $grant->current()))
            ->when($status && $status !== 'eligible', fn ($q) => $q->whereHas('foundingMembership', fn ($m) => $m->where('status', $status)))
            ->orderByDesc('awaiting_review')->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return view('admin.founding', [
            'filters' => $filters, 'companies' => $companies, 'program' => FoundingProgram::overview(),
            'pending' => FoundingEmployer::where('status', 'pending')->has('company')->count(),
        ]);
    }

    public function decide(Request $request, int $company, string $action, FoundingProgram $program): RedirectResponse
    {
        $data = $request->validate(['reason' => in_array($action, ['decline', 'revoke'], true) ? 'required|string|max:500' : 'nullable|string|max:500']);
        $program->decide($request->user(), $company, $action, $data['reason'] ?? null);

        return back()->with('notice', match ($action) {
            'decline' => 'Application declined.',
            'revoke' => 'Founding membership revoked.',
            default => 'Founding employer enrolled with 90 days of Pro.',
        });
    }
}
