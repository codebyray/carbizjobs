<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class EmployerFeedRun extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
