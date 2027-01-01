<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FinalistDecision extends Model
{
    protected $hidden = ['reason'];

    protected function casts(): array
    {
        return ['reason' => 'encrypted'];
    }
}
