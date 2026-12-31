<?php

namespace App\Models;

use App\Enums\ApplicationTemplate;
use Illuminate\Database\Eloquent\Model;

final class ApplicationResponseTemplate extends Model
{
    protected $hidden = ['body'];

    protected function casts(): array
    {
        return ['kind' => ApplicationTemplate::class, 'body' => 'encrypted'];
    }
}
