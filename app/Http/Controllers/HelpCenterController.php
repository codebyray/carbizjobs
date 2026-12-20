<?php

namespace App\Http\Controllers;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class HelpCenterController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'audience' => ['nullable', Rule::in(['candidate', 'employer'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['q'] ?? '');
        $audience = $filters['audience'] ?? null;
        $articles = HelpArticle::published()->with('category')
            ->when($audience, fn ($q) => $q->whereIn('audience', [$audience, 'everyone']))
            ->matching($search)->orderByDesc('views')->orderBy('title');

        if ($search !== '' || $audience) {
            $results = $articles->paginate(10)->withQueryString();

            return view('help.index', compact('search', 'audience', 'results'));
        }

        $categories = HelpCategory::visible()->withCount('publishedArticles')->get();
        $popular = (clone $articles)->limit(5)->get();
        $faqs = HelpArticle::published()->where('is_faq', true)->orderBy('title')
            ->get(['title', 'summary', 'slug', 'audience']);

        return view('help.index', compact('search', 'audience', 'categories', 'popular', 'faqs'));
    }

    public function category(string $slug): View
    {
        $category = HelpCategory::visible()->whereSlug($slug)->firstOrFail();
        $results = $category->publishedArticles()->orderBy('title')->paginate(12);

        return view('help.index', ['category' => $category, 'results' => $results, 'search' => '', 'audience' => null]);
    }

    public function article(Request $request, string $slug): View
    {
        $article = HelpArticle::published()->with('category')->whereSlug($slug)->firstOrFail();
        $key = 'help.viewed.'.$article->id;
        if ($request->isMethod('GET') && ! $request->session()->has($key) && ! $request->prefetch()) {
            // Do not change the article's editorial update date when recording views.
            HelpArticle::published()->whereKey($article)->toBase()->increment('views');
            $request->session()->put($key, true);
        }
        $related = $article->category->publishedArticles()->whereKeyNot($article->id)
            ->orderByDesc('views')->orderBy('title')->limit(4)->get();

        $vote = $article->votes()->where('voter', $this->voter($request, $article))->value('helpful');

        return view('help.article', compact('article', 'related', 'vote'));
    }

    public function feedback(Request $request, string $slug): JsonResponse|RedirectResponse
    {
        $article = HelpArticle::published()->whereSlug($slug)->firstOrFail();
        $request->validate(['helpful' => ['required', 'boolean']]);
        $helpful = $request->boolean('helpful');

        $article->votes()->upsert([
            ['voter' => $this->voter($request, $article), 'helpful' => $helpful],
        ], ['help_article_id', 'voter'], ['helpful']);

        $message = 'Thanks for your feedback!';

        return $request->expectsJson()
            ? response()->json(compact('helpful', 'message'))
            : redirect($article->publicUrl().'#article-feedback')->with('notice', $message);
    }

    private function voter(Request $request, HelpArticle $article): string
    {
        // Use a separate key for each article without storing account IDs, cookies or IPs.
        $reader = $request->user() ? 'user:'.$request->user()->id : 'guest:'.$request->session()->getId();

        return hash_hmac('sha256', 'help:'.$article->id.':'.$reader, config('app.key'));
    }
}
