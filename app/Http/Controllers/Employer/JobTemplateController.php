<?php

namespace App\Http\Controllers\Employer;

use App\Models\JobListing;
use App\Models\JobTemplate;
use App\Models\PlatformSetting;
use App\Support\AutomotiveDetails;
use App\Support\JobTemplateLibrary;
use App\Support\ListingFields;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JobTemplateController
{
    public function index(Request $request): View
    {
        return view('employer.listings.templates', [
            'templates' => $request->user()->jobTemplates()->latest('updated_at')->latest('id')->paginate(9),
            'starters' => JobTemplateLibrary::starters(),
            'posting' => PlatformSetting::option('posting'),
            'company' => $request->integer('company') ?: null,
        ]);
    }

    public function create(Request $request): View
    {
        $starter = $request->query('starter');
        if ($request->has('listing')) {
            abort_if($starter !== null, 404);
            $job = JobListing::findOrFail($request->integer('listing'));
            Gate::authorize('duplicate', $job);

            return $this->form(new JobTemplate([
                'name' => Str::limit($job->title, 100, ''),
                ...$job->only(JobTemplate::FIELDS),
            ]));
        }

        $template = JobTemplateLibrary::resolve($request->user(), $starter) ?? new JobTemplate;
        abort_if($template->exists, 404);

        return $this->form($template, config('job-templates')[$starter]['ideas'] ?? []);
    }

    public function edit(Request $request, int $template): View
    {
        return $this->form($request->user()->jobTemplates()->findOrFail($template));
    }

    private function form(JobTemplate $template, array $ideas = []): View
    {
        return view('employer.listings.template-form', [
            ...JobTemplateLibrary::formOptions(),
            'template' => $template,
            'ideas' => $ideas,
        ]);
    }

    public function save(Request $request, ?int $template = null): RedirectResponse
    {
        $templates = $request->user()->jobTemplates();
        $record = $template === null ? $templates->make() : $templates->findOrFail($template);
        $unique = Rule::unique('job_templates')->where('user_id', $request->user()->id)->ignore($record->id);
        $duplicate = 'You already have a template with this name.';
        $request->merge(AutomotiveDetails::input($request->all()));
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:100', $unique],
            ...(new ListingFields)->roleRules(),
        ], ['name.unique' => $duplicate]);

        try {
            $record->fill($fields + ['is_confidential' => false])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => $duplicate]);
        }

        return to_route('employer.templates.index')->with('notice', 'Job template saved.');
    }

    public function destroy(Request $request, int $template): RedirectResponse
    {
        $request->user()->jobTemplates()->findOrFail($template)->delete();

        return to_route('employer.templates.index')->with('notice', 'Job template deleted.');
    }
}
