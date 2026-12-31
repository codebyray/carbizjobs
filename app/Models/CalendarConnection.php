<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CalendarConnection extends Model
{
    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }
}
