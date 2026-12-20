<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'position', 'icon'])]
final class HelpCategory extends Model
{
    public const ICONS = [
        'magnifying-glass' => 'Search', 'briefcase' => 'Jobs', 'building-office' => 'Employers',
        'shield-check' => 'Security', 'bookmark' => 'Saved jobs', 'bell' => 'Alerts',
        'credit-card' => 'Payments', 'book-open' => 'Guide', 'user-circle' => 'Account',
    ];

    public function articles(): HasMany
    {
        return $this->hasMany(HelpArticle::class);
    }

    public function publishedArticles(): HasMany
    {
        return $this->articles()->published();
    }

    public static function visible(): Builder
    {
        return self::whereHas('publishedArticles')->orderBy('position')->orderBy('name');
    }

    public function publicUrl(): string
    {
        return route('help.category', $this->slug);
    }
}
