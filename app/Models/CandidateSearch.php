<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CandidateSearch extends Model
{
    public const FREQUENCIES = ['off' => 'Off', 'instant' => 'Instant', 'daily' => 'Daily', 'weekly' => 'Weekly'];

    protected $hidden = ['filters'];

    protected function casts(): array
    {
        return ['filters' => 'encrypted:array', 'next_check_at' => 'immutable_datetime'];
    }
}
