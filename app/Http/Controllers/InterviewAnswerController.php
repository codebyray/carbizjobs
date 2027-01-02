<?php

namespace App\Http\Controllers;

use App\Models\InterviewAnswer;
use App\Models\InterviewQuestion;
use App\Services\InterviewAnswerSources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class InterviewAnswerController
{
    public function __construct(private readonly InterviewAnswerSources $sources) {}

    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()->view('interviews.answers.'.$view, $data, $status)
            ->header('Cache-Control', 'private, no-store');
    }

    private function classificationRules(array $roles, bool $saving = false): array
    {
        return [
            'kind' => [$saving ? 'required' : 'nullable', 'string', Rule::in(array_keys(InterviewAnswer::KINDS))],
            'role' => ['nullable', 'string', Rule::in(array_keys($roles))],
            'competency' => [$saving ? 'required' : 'nullable', 'string', Rule::in(array_keys(InterviewAnswer::COMPETENCIES))],
        ];
    }

    public function index(Request $request): Response
    {
        $roles = InterviewQuestion::roles();
        $filters = array_filter($request->validate($this->classificationRules($roles)));
        $answers = InterviewAnswer::ownedBy($request->user())->where($filters)
            ->latest('updated_at')->latest('id')->paginate(12)->appends($filters);

        return $this->page('index', compact('answers', 'roles', 'filters') + $this->sources->choices($request->user()));
    }

    public function choices(Request $request): JsonResponse
    {
        $answers = InterviewAnswer::ownedBy($request->user())->latest('updated_at')->latest('id')
            ->get(['id', 'title', 'kind', 'competency'])->map(fn ($answer) => [
                'url' => route('interviews.answers.text', $answer),
                'label' => InterviewAnswer::KINDS[$answer->kind].' · '.$answer->title.' · '.InterviewAnswer::COMPETENCIES[$answer->competency],
            ]);

        return response()->json($answers)->header('Cache-Control', 'private, no-store');
    }

    public function text(Request $request, int $id): JsonResponse
    {
        $answer = InterviewAnswer::ownedBy($request->user())->findOrFail($id);

        return response()->json(['text' => $answer->narrative()])->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $roles = InterviewQuestion::roles();
        $choices = $this->sources->choices($user);
        $input = $request->validate([
            'project' => 'sometimes|integer|min:1|prohibits:practice,example',
            'practice' => 'sometimes|integer|min:1|prohibits:example',
            'position' => 'required_with:practice|integer|min:0',
            'example' => 'sometimes|integer|min:1',
            'kind' => $this->classificationRules($roles)['kind'],
        ]);
        if (isset($input['example'])) {
            $example = InterviewAnswer::ownedBy($user)->where('kind', 'accomplishment')->findOrFail($input['example']);
            $fields = ['kind' => 'star', 'revision' => 0] + $this->sources->fields($example, $user);
        } elseif (isset($input['project'])) {
            $fields = $this->sources->fromProject($user, (int) $input['project'], $choices['skills']);
        } elseif (isset($input['practice'])) {
            $fields = $this->sources->fromPractice($user, (int) $input['practice'], (int) $input['position'], $roles);
        } else {
            $fields = ['kind' => $input['kind'] ?? 'star'];
        }

        return $this->page('form', compact('fields', 'roles') + $choices + ['id' => null]);
    }

    public function edit(Request $request, int $id): Response
    {
        $user = $request->user();
        $answer = InterviewAnswer::ownedBy($user)->findOrFail($id);
        $fields = $this->sources->fields($answer, $user);

        return $this->page('form', compact('id', 'fields') + $this->sources->choices($user) + ['roles' => InterviewQuestion::roles()]);
    }

    public function save(Request $request, ?int $id = null): RedirectResponse|Response
    {
        $user = $request->user();
        $roles = InterviewQuestion::roles();

        return DB::transaction(function () use ($user, $roles, $id, $request) {
            $choices = $this->sources->choices($user, true);
            $answer = $id ? InterviewAnswer::ownedBy($user)->lockForUpdate()->findOrFail($id) : new InterviewAnswer;
            $rules = $this->classificationRules($roles, saving: true);
            if ($answer->exists) {
                $rules['kind'][] = Rule::in([$answer->kind]);
            }
            $rules += [
                'title' => 'required|string|max:120',
                'month' => 'nullable|date_format:Y-m|after_or_equal:1900-01|before_or_equal:'.today()->format('Y-m'),
                'question' => 'nullable|string|max:600',
                'revision' => 'required|integer|min:0',
                'portfolio_project_id' => ['nullable', 'integer', Rule::in($choices['projects']->keys()->all())],
                'candidate_certification_id' => ['nullable', 'integer', Rule::in($choices['certificates']->keys()->all())],
                'skills' => ['sometimes', 'array', 'list', 'max:12'],
                'skills.*' => ['string', 'distinct', Rule::in(array_keys($choices['skills']))],
            ];
            foreach (InterviewAnswer::PARTS as $key => [, , $limit]) {
                $rules[$key] = (in_array($key, ['action', 'result'], true) ? 'required' : 'nullable|required_if:kind,star')."|string|max:$limit";
            }

            // Redisplay invalid drafts in this response only. Private text never enters session-wide old input.
            $input = Arr::only($request->all(), array_keys($rules));
            $validator = Validator::make($input, $rules, [
                'skills.*.in' => 'Choose a skill currently on your profile.',
                'portfolio_project_id.in' => 'Select a project from your portfolio or remove the link.',
                'candidate_certification_id.in' => 'Select one of your current certifications or remove the link.',
            ]);
            $conflict = $request->integer('revision') !== ($answer->revision ?? 0);
            if ($validator->fails() || $conflict) {
                $fields = array_filter($input, 'is_scalar');
                if ($answer->exists) {
                    $fields['kind'] = $answer->kind;
                }
                $fields['skills'] = array_filter((array) $request->input('skills'), 'is_string');
                $problems = $validator->errors()->all();

                return $this->page('form', compact('id', 'fields', 'problems', 'roles', 'conflict') + $choices, $conflict ? 409 : 422);
            }

            $data = $validator->validated();
            $details = Arr::only($data, ['action', 'result', 'month']);
            if ($data['kind'] === 'star') {
                $details += Arr::only($data, ['question', 'situation', 'task']);
            }
            if ($user->can('profile.own.view')) {
                $answer->portfolio_project_id = $data['portfolio_project_id'] ?? null;
                $answer->candidate_certification_id = $data['candidate_certification_id'] ?? null;
                $details['skills'] = $data['skills'] ?? [];
            } else {
                $details['skills'] = $answer->details['skills'] ?? [];
            }
            $answer->user_id = $user->id;
            $answer->title = $data['title'];
            $answer->role = $data['role'] ?? null;
            $answer->competency = $data['competency'];
            $answer->kind = $data['kind'];
            $answer->details = $details;
            $answer->revision = ($answer->revision ?? 0) + 1;
            $answer->saveOrFail();

            return to_route('interviews.answers.index')->with('notice', InterviewAnswer::KINDS[$answer->kind].' saved privately.');
        });
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $deleted = InterviewAnswer::ownedBy($request->user())->whereKey($id)->where('revision', $request->integer('revision'))->delete();
        if (! $deleted) {
            InterviewAnswer::ownedBy($request->user())->findOrFail($id);

            return to_route('interviews.answers.index')->withErrors(['revision' => 'This entry changed. Review it before deleting.']);
        }

        return to_route('interviews.answers.index')->with('notice', 'Library entry deleted.');
    }
}
