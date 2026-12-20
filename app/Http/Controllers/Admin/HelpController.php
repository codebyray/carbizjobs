<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class HelpController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'status' => ['nullable', Rule::in(array_keys(HelpArticle::STATUSES))],
            'category' => 'nullable|integer|exists:help_categories,id',
        ]);
        $categories = HelpCategory::withCount(['articles', 'publishedArticles'])->orderBy('position')->orderBy('name')->get();
        $articles = HelpArticle::with('category')
            ->withCount([
                'votes as helpful_count' => fn ($q) => $q->where('helpful', true),
                'votes as unhelpful_count' => fn ($q) => $q->where('helpful', false),
            ])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('help_category_id', $category))
            ->matching(trim($filters['q'] ?? ''))->latest('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('admin.help.index', compact('articles', 'categories', 'filters'));
    }

    public function article(?HelpArticle $article = null): View
    {
        $categories = HelpCategory::orderBy('position')->orderBy('name')->get();

        return view('admin.help.article', compact('article', 'categories'));
    }

    public function category(?HelpCategory $category = null): View
    {
        return view('admin.help.category', compact('category'));
    }

    public function saveArticle(Request $request, ?HelpArticle $article = null): RedirectResponse
    {
        $data = $request->validate([
            'help_category_id' => 'required|integer|exists:help_categories,id',
            'title' => 'required|string|max:150',
            'summary' => 'required|string|max:255',
            'body' => 'required|string|max:15000',
            'audience' => ['required', Rule::in(array_keys(HelpArticle::AUDIENCES))],
            'status' => ['required', Rule::in(array_keys(HelpArticle::STATUSES))],
            'is_faq' => 'sometimes|boolean',
        ]);
        $data['is_faq'] = $request->boolean('is_faq');
        $saved = $this->save($request, $article ?? new HelpArticle, $data);

        return to_route('admin.help.edit', $saved)->with('notice', match ($saved->status) {
            'published' => 'Help article published.', 'archived' => 'Help article archived.', default => 'Draft saved.',
        });
    }

    public function saveCategory(Request $request, ?HelpCategory $category = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'description' => 'required|string|max:255',
            'position' => 'required|integer|between:0,9999',
            'icon' => ['required', Rule::in(array_keys(HelpCategory::ICONS))],
        ]);
        $this->save($request, $category ?? new HelpCategory, $data);

        return to_route('admin.help.index')->with('notice', 'Help category saved.');
    }

    private function save(Request $request, HelpArticle|HelpCategory $record, array $data): HelpArticle|HelpCategory
    {
        $creating = ! $record->exists;
        if ($creating) {
            $request->merge(['slug' => $request->input('slug') ?: Str::slug($data['title'] ?? $data['name'])]);
            $data += $request->validate(['slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', Rule::unique($record->getTable())]]);
        } else {
            $request->validate(['revision' => 'required|integer|min:1']);
        }

        return DB::transaction(function () use ($request, $record, $data, $creating) {
            if (! $creating) {
                $record = $record::lockForUpdate()->findOrFail($record->id);
                if ($record->revision !== $request->integer('revision')) {
                    throw ValidationException::withMessages(['revision' => 'Another editor saved changes. Copy your work, then reopen this page to see the latest version.']);
                }
                $record->revision++;
            }
            $type = $record instanceof HelpArticle ? 'article' : 'category';
            $before = $record->only(array_diff(array_keys($data), ['body']));
            $record->fill($data);
            if ($record instanceof HelpArticle && $record->status === 'published' && trim(strip_tags($record->content())) === '') {
                throw ValidationException::withMessages(['body' => 'Add visible article text before publishing.']);
            }
            $record->saveOrFail();
            $event = AdminAuditEvent::begin($request->user(), $record, 'help-'.$type.($creating ? '-created' : '-updated'));
            $event->compare($before + ['revision' => $creating ? null : $record->revision - 1],
                $record->only(array_keys($before)) + ['revision' => $record->revision ?? 1]);
            $event->finish('completed');

            return $record;
        });
    }
}
