<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ScreeningSet extends Model
{
    protected function casts(): array
    {
        return ['questions' => 'array'];
    }
}
