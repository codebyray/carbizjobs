<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['help_category_id', 'slug', 'title', 'summary', 'body', 'status', 'audience', 'is_faq'])]
final class HelpArticle extends Model
{
    public const AUDIENCES = ['candidate' => 'Candidates', 'employer' => 'Employers', 'everyone' => 'Everyone'];

    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'];

    public function votes(): HasMany
    {
        return $this->hasMany(HelpArticleVote::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(HelpCategory::class, 'help_category_id');
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', 'published');
    }

    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }
        $like = fn ($term) => '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        foreach (array_unique(preg_split('/\s+/u', $search, 10)) as $word) {
            $pattern = $like($word);
            $query->where(function (Builder $q) use ($pattern) {
                $q->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("summary LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("body LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('category', fn ($category) => $category->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]));
            });
        }
        $query->orderByRaw("CASE WHEN title LIKE ? ESCAPE '!' THEN 0 ELSE 1 END", [$like($search)]);
    }

    public function publicUrl(): string
    {
        return route('help.article', $this->slug);
    }

    public function content(): string
    {
        return Str::markdown($this->body, [
            'html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20,
        ]);
    }
}
