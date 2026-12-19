<?php

namespace App\Models;

use App\Models\Concerns\TargetsJob;
use Illuminate\Database\Eloquent\Model;

class SavedJob extends Model
{
    use TargetsJob;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
