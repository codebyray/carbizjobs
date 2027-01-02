<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\InterviewQuestion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterviewQuestionController
{
    public function index(Request $request): View
    {
        $roles = InterviewQuestion::roles();
        $filters = $request->validate([
            'role' => ['nullable', 'string', Rule::in(['shared', ...array_keys($roles)])],
            'topic' => ['nullable', 'string', Rule::in(array_keys(InterviewQuestion::TOPICS))],
            'published' => 'nullable|boolean',
            'q' => 'nullable|string|max:100',
        ]);
        $questions = InterviewQuestion::query()
            ->when(isset($filters['published']), fn ($q) => $q->where('published', $filters['published']))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role === 'shared' ? null : $role))
            ->when($filters['topic'] ?? null, fn ($q, $topic) => $q->where('topic', $topic))
            ->when($filters['q'] ?? null, fn ($q, $text) => $q->where('title', 'like', '%'.$text.'%'))
            ->latest('updated_at')->latest('id')->paginate(15)->withQueryString();

        return view('admin.interview-questions.index', compact('questions', 'roles', 'filters'));
    }

    public function form(?int $id = null): View
    {
        $question = $id ? InterviewQuestion::findOrFail($id) : new InterviewQuestion;
        $roles = InterviewQuestion::roles();

        return view('admin.interview-questions.form', compact('question', 'roles'));
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['present', 'nullable', 'string', Rule::in(array_keys(InterviewQuestion::roles()))],
            'topic' => ['required', 'string', Rule::in(array_keys(InterviewQuestion::TOPICS))],
            'title' => 'required|string|max:600',
            'guidance' => 'required|string|max:1000',
            'published' => 'required|boolean',
        ]);
        DB::transaction(function () use ($id, $request, $data) {
            $question = $id ? $this->lock($request, $id) : new InterviewQuestion;
            $before = $question->only(array_keys($data));
            $question->forceFill($data);
            $question->revision = ($question->revision ?? 0) + 1;
            $question->saveOrFail();
            $event = AdminAuditEvent::begin($request->user(), $question, $id ? 'question-update' : 'question-create');
            $event->compare($before, $question->only(array_keys($data)));
            $event->finish('completed');
        });

        return to_route('admin.interview-questions.index')->with('notice', $data['published'] ? 'Question published.' : 'Question saved as a draft.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $question = $this->lock($request, $id);
            $event = AdminAuditEvent::begin($request->user(), $question, 'question-delete');
            $event->compare($question->only(['title', 'topic', 'role', 'published']), []);
            $question->delete();
            $event->finish('completed');
        });

        return to_route('admin.interview-questions.index')->with('notice', 'Question deleted.');
    }

    private function lock(Request $request, int $id): InterviewQuestion
    {
        $request->validate(['revision' => 'required|integer|min:1']);
        $question = InterviewQuestion::lockForUpdate()->findOrFail($id);
        if ($question->revision !== $request->integer('revision')) {
            throw ValidationException::withMessages(['revision' => 'This question changed. Reload before editing it.']);
        }

        return $question;
    }
}
