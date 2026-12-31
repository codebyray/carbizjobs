<?php

namespace App\Http\Controllers\Employer;

use App\Events\PortalChanged;
use App\Services\EmployerActions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ActionCenterController
{
    public function index(Request $request, EmployerActions $actions): View
    {
        $request->validate([
            'kind' => ['nullable', Rule::in(array_keys(EmployerActions::FILTERS))],
            'page' => 'sometimes|integer|min:1|max:100000',
        ]);

        return view('employer.actions.index', $actions->queue($request->user(), $request->input('kind'), $request->integer('page', 1)));
    }

    public function deadlines(Request $request): RedirectResponse
    {
        $rules = array_fill_keys(array_keys(EmployerActions::DEFAULTS), 'required|integer|min:1|max:30');
        $rules['response'] .= '|gte:review';
        $data = $request->validate($rules, ['response.gte' => 'The response deadline must be at least as long as the review deadline.']);
        $user = $request->user();
        $user->recruiting_deadlines = array_map('intval', $data);
        $user->saveOrFail();
        PortalChanged::notify($user);

        return back(fallback: route('employer.actions.index'))->with('notice', 'Recruiting deadlines saved.');
    }
}
