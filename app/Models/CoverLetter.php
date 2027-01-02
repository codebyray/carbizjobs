<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CoverLetter extends Model
{
    public const LIMIT = 30;

    protected $hidden = ['user_id', 'label', 'content', 'target', 'revision'];

    protected function casts(): array
    {
        return ['label' => 'encrypted', 'content' => 'encrypted:array', 'target' => 'encrypted'];
    }
}
