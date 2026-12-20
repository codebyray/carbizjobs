<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class HelpArticleVote extends Model
{
    protected function casts(): array
    {
        return ['helpful' => 'boolean'];
    }
}
