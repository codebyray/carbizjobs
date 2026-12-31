<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TrainingRecord extends Model
{
    protected $hidden = ['user_id', 'title', 'provider'];

    protected function casts(): array
    {
        return ['title' => 'encrypted', 'provider' => 'encrypted', 'completed_on' => 'immutable_date',
            'hours' => 'float', 'revision' => 'integer'];
    }
}
