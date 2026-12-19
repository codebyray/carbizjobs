<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ZipCode extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_code');
    }

    public function jobListings(): HasMany
    {
        return $this->hasMany(JobListing::class, 'zip_code');
    }

    public function externalJobs(): HasMany
    {
        return $this->hasMany(ExternalJob::class, 'zip_code');
    }
}
