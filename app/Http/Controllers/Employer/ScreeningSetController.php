<?php

namespace App\Http\Controllers\Employer;

use App\Models\JobListing;
use App\Models\ScreeningSet;
use App\Support\ScreeningQuestions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ScreeningSetController
{
    public function index(Request $request): View
    {
        return view('employer.screening.index', [
            'sets' => $request->user()->screeningSets()->latest('updated_at')->latest('id')->paginate(10),
        ]);
    }

    public function form(Request $request, ?int $set = null): View
    {
        $record = $set !== null ? $request->user()->screeningSets()->findOrFail($set) : new ScreeningSet;
        if ($set === null && $request->has('starter')) {
            $starter = $request->query('starter');
            $sets = config('screening');
            abort_unless(is_string($starter) && isset($sets[$starter]), 404);
            $record->name = $starter;
            $record->questions = ScreeningQuestions::definitions($sets[$starter]);
        } elseif ($set === null && $request->has('listing')) {
            $listing = JobListing::findOrFail($request->integer('listing'));
            Gate::authorize('duplicate', $listing);
            abort_unless($listing->acceptsOnSite() && $listing->application_questions, 404);
            $record->questions = $listing->screeningQuestions();
        }

        return view('employer.screening.form', compact('record'));
    }

    public function save(Request $request, ?int $set = null): RedirectResponse
    {
        $sets = $request->user()->screeningSets();
        $record = $set === null ? $sets->make() : $sets->findOrFail($set);
        ScreeningQuestions::prepare($request);
        $duplicate = 'You already have a question set with this name.';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('screening_sets')->where('user_id', $request->user()->id)->ignore($record->id)],
            ...ScreeningQuestions::rules(required: true),
        ], ['name.unique' => $duplicate] + ScreeningQuestions::MESSAGES);

        $record->name = $data['name'];
        $record->questions = ScreeningQuestions::definitions($data['application_questions']);
        try {
            $record->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => $duplicate]);
        }

        return to_route('employer.templates.questions.index')->with('notice', 'Question set saved.');
    }

    public function destroy(Request $request, int $set): RedirectResponse
    {
        $request->user()->screeningSets()->findOrFail($set)->delete();

        return to_route('employer.templates.questions.index')->with('notice', 'Question set deleted.');
    }
}
