<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'month'])]
class ProviderMonth extends Model
{
    protected function casts(): array
    {
        return ['period_end' => 'datetime'];
    }

    public static function forProvider(string $slug, ?string $month = null): self
    {
        return self::firstOrCreate(['slug' => $slug, 'month' => $month ?? now('UTC')->startOfMonth()->toDateString()]);
    }
}
