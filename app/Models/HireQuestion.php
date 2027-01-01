<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class HireQuestion extends Model
{
    protected $hidden = ['question', 'answer'];

    protected function casts(): array
    {
        return ['question' => 'encrypted', 'answer' => 'encrypted', 'answered_at' => 'immutable_datetime'];
    }
}
