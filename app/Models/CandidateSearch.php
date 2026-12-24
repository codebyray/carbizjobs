<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CandidateSearch extends Model
{
    protected $hidden = ['filters'];

    protected function casts(): array
    {
        return ['filters' => 'encrypted:array'];
    }
}
