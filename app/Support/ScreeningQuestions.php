<?php

namespace App\Support;

use App\Enums\LinkType;
use App\Models\JobListing;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ScreeningQuestions
{
    public const TYPES = ['text' => 'Written response', 'yes_no' => 'Yes or no', 'choice' => 'Multiple choice', 'number' => 'Number'];

    public const NUMBER = 'regex:/^-?[0-9]{1,9}(?:\.[0-9]{1,2})?$/D';

    // Original listings and CSV imports store plain prompts.
    public static function definitions(?array $questions): array
    {
        return array_map(fn ($question) => is_string($question)
            ? ['prompt' => $question, 'type' => 'text', 'required' => true, 'choices' => []]
            : [
                'prompt' => $question['prompt'], 'type' => $question['type'], 'required' => (bool) $question['required'],
                'choices' => $question['type'] === 'choice' ? $question['choices'] : [],
            ], $questions ?? []);
    }

    public static function prepare(Request $request): void
    {
        $rows = $request->input('application_questions');
        if (! is_array($rows)) {
            return;
        }
        foreach ($rows as &$row) {
            if (! is_array($row)) {
                continue;
            }
            if (is_string($row['prompt'] ?? null)) {
                $row['prompt'] = Str::squish($row['prompt']);
            }
            if (is_string($row['choices'] ?? null)) {
                $row['choices'] = preg_split('/\R/u', $row['choices']);
            }
            if (is_array($row['choices'] ?? null)) {
                $row['choices'] = array_map(fn ($choice) => is_string($choice) ? Str::squish($choice) : $choice, $row['choices']);
            }
        }
        $request->merge(['application_questions' => $rows]);
    }

    public static function listingRules(array $input): array
    {
        if (($input['link_type'] ?? null) !== LinkType::OnSite->value) {
            return ['application_questions' => ['exclude']];
        }

        if (is_array($input['application_questions'][0] ?? null)) {
            return self::rules();
        }

        return [
            'application_questions' => ['array', 'list', 'max:'.JobListing::MAX_QUESTIONS],
            'application_questions.*' => ['nullable', 'string', 'max:200', 'distinct:ignore_case'],
        ];
    }

    public const MESSAGES = [
        'application_questions.required' => 'Add at least one question.',
        'application_questions.*.prompt.required' => 'Enter a prompt for question :position.',
        'application_questions.*.prompt.distinct' => 'Question :position repeats another prompt. Enter a different question.',
        'application_questions.*.choices.required' => 'Enter at least two choices for question :position.',
        'application_questions.*.choices.min' => 'Enter at least two choices for question :position.',
        'application_questions.*.choices.max' => 'Use no more than eight choices for question :position.',
        'application_questions.*.choices.*.distinct' => 'Remove the duplicate choice from question :position.',
        'application_questions.*.choices.*.required' => 'Remove blank lines from the choices for question :position.',
        'application_questions.*.choices.*.max' => 'Keep each choice for question :position to 100 characters or fewer.',
    ];

    public static function rules(bool $required = false): array
    {
        $rules = [
            'application_questions' => [$required ? 'required' : 'sometimes', 'array', 'list', 'min:1', 'max:'.JobListing::MAX_QUESTIONS],
            'application_questions.*' => ['required', 'array:prompt,type,required,choices'],
            'application_questions.*.prompt' => ['required', 'string', 'max:200', 'distinct:ignore_case'],
            'application_questions.*.type' => ['required', 'string', Rule::in(array_keys(self::TYPES))],
            'application_questions.*.required' => ['required', 'boolean'],
        ];
        // Scope distinct choices to one question. Different questions can share the same options.
        for ($i = 0; $i < JobListing::MAX_QUESTIONS; $i++) {
            $key = "application_questions.$i";
            $rules["$key.choices"] = ["exclude_unless:$key.type,choice", 'required', 'array', 'list', 'min:2', 'max:8'];
            $rules["$key.choices.*"] = ['required', 'string', 'max:100', 'distinct:ignore_case'];
        }

        return $rules;
    }

    public const FILTERS = [
        'contains' => 'Contains', 'equals' => 'Equals', 'min' => 'Number at least', 'max' => 'Number at most',
        'answered' => 'Answered', 'skipped' => 'Skipped',
    ];

    // Both conditions must match the same submitted response, even after the job changes.
    public static function matches(array $responses, array $filters): bool
    {
        $target = $filters['answer'] ?? null;
        foreach ($responses as $response) {
            if (isset($filters['question']) && ! Str::contains($response['question'], $filters['question'], ignoreCase: true)) {
                continue;
            }
            $answer = $response['answer'] ?? null;
            $numeric = ($response['type'] ?? null) === 'number' && is_numeric($answer);
            if (match ($filters['match'] ?? 'contains') {
                'answered' => filled($answer),
                'skipped' => blank($answer),
                'min' => $numeric && (float) $answer >= (float) $target,
                'max' => $numeric && (float) $answer <= (float) $target,
                'equals' => filled($answer) && ($numeric && is_numeric($target)
                    ? (float) $answer === (float) $target
                    : Str::lower($answer) === Str::lower($target)),
                'contains' => $target === null || (filled($answer) && Str::contains($answer, $target, ignoreCase: true)),
            }) {
                return true;
            }
        }

        return false;
    }

    public static function responses(Request $request, array $questions): array
    {
        $rules = ['answers' => $questions
            ? [collect($questions)->contains('required', true) ? 'required' : 'sometimes', 'array:'.implode(',', array_keys($questions))]
            : ['prohibited']];
        foreach ($questions as $index => $question) {
            $rules["answers.$index"] = [
                'bail', $question['required'] ? 'required' : 'nullable', 'string',
                match ($question['type']) {
                    'yes_no' => Rule::in(['Yes', 'No']),
                    'choice' => function ($attribute, $value, $fail) use ($question, $index) {
                        if (! in_array($value, $question['choices'], true)) {
                            $fail('Choose a listed answer for question '.($index + 1).'.');
                        }
                    },
                    'number' => self::NUMBER,
                    'text' => 'max:1000',
                },
            ];
        }
        $data = $request->validate($rules, [
            'answers.required' => 'Answer the required employer questions.',
            'answers.*.required' => 'Please answer question :position.',
            'answers.*.in' => 'Choose a listed answer for question :position.',
            'answers.*.regex' => 'Enter a number with up to nine digits and two decimal places for question :position.',
        ]);

        $responses = [];
        foreach ($questions as $index => $question) {
            $responses[] = [
                'question' => $question['prompt'], 'type' => $question['type'],
                'required' => $question['required'], 'answer' => $data['answers'][$index] ?? null,
            ];
        }

        return $responses;
    }
}
