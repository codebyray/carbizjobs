<?php

namespace App\Http\Controllers;

use App\Enums\EmployerStatus;
use App\Models\Department;
use App\Models\HireChecklist;
use App\Models\HireTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class HireChecklistController
{
    private function companies(User $user): Builder
    {
        return $user->employers()->where('status', EmployerStatus::Active)->getQuery();
    }

    public function index(Request $request): Response
    {
        $companies = $this->companies($request->user())->orderBy('name')->get(['id', 'name']);
        $company = $request->filled('company') ? $companies->find($request->integer('company')) ?? abort(404) : $companies->first();
        $templates = HireChecklist::where('owner_id', $request->user()->id)->where('employer_id', $company?->id)
            ->with('department')->orderBy('name')->paginate(10)->withQueryString();
        $starters = HireChecklist::starters();

        return response()->view('hires.templates.index', compact('templates', 'starters', 'companies', 'company'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function form(Request $request, int $company, ?int $template = null): Response
    {
        $user = $request->user();
        $company = $this->companies($user)->findOrFail($company);
        $departments = Department::where('is_active', true)->orderBy('sort_order')->get();
        $template = $template ? HireChecklist::where('owner_id', $user->id)->where('employer_id', $company->id)->findOrFail($template) : null;
        $starter = ! $template && $request->filled('starter') ? HireChecklist::starters()[(string) $request->string('starter')] ?? abort(404) : null;
        $department = $template?->department_id ?? $departments->firstWhere('slug', $starter['department'] ?? null)?->id;
        $items = $template?->items ?? $starter['items'] ?? [['title' => '', 'assignee' => 'employer', 'day_offset' => 0]];

        return response()->view('hires.templates.form', compact('company', 'departments', 'template', 'starter', 'department', 'items'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $company, ?int $template = null): RedirectResponse
    {
        return DB::transaction(function () use ($request, $company, $template) {
            $user = $request->user();
            $this->companies($user)->lockForUpdate()->findOrFail($company);
            $record = $template !== null ? HireChecklist::where('owner_id', $user->id)->where('employer_id', $company)
                ->lockForUpdate()->findOrFail($template) : new HireChecklist;
            $index = to_route('hires.templates.index', ['company' => $company]);
            if ($record->exists && $request->integer('revision') !== $record->revision) {
                return $index->withErrors(['revision' => 'This template changed. Open the latest version before editing.']);
            }
            if ($request->isMethod('delete')) {
                $record->delete();

                return $index->with('notice', 'Template deleted. Existing checklists are unchanged.');
            }

            $rules = [
                'name' => ['required', 'string', 'max:100', Rule::unique('hire_checklists')->where('owner_id', $user->id)
                    ->where('employer_id', $company)->ignore($record)],
                'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
                'items' => 'required|array|list|max:'.HireChecklist::MAX_ITEMS,
                'items.*' => 'required|array:title,assignee,day_offset',
            ];
            foreach (HireTask::RULES as $field => $rule) {
                $rules['items.*.'.$field] = $rule;
            }
            $input = $request->validate($rules);
            $items = collect($input['items'])->map(fn ($item) => [
                'title' => str($item['title'])->squish()->toString(),
                'assignee' => $item['assignee'], 'day_offset' => (int) $item['day_offset'],
            ]);
            if ($items->unique(fn ($item) => mb_strtolower($item['title']))->count() !== $items->count()) {
                throw ValidationException::withMessages(['items' => 'Give each task a different title.']);
            }

            $record->owner_id = $user->id;
            $record->employer_id = $company;
            $record->name = $input['name'];
            $record->department_id = $input['department_id'] ?? null;
            $record->items = $items->all();
            $record->revision = ($record->revision ?? 0) + 1;
            $record->saveOrFail();

            return $index->with('notice', 'Checklist template saved.');
        }, 3);
    }
}
