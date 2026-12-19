<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Department extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(JobCategory::class);
    }

    public function jobListings(): HasManyThrough
    {
        return $this->hasManyThrough(JobListing::class, JobCategory::class);
    }

    public function externalJobs(): HasManyThrough
    {
        return $this->hasManyThrough(ExternalJob::class, JobCategory::class);
    }
}
