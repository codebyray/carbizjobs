<?php

namespace App\Models;

use App\Enums\EmployerStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable(['name', 'website', 'logo_path', 'description', 'phone', 'address', 'city', 'state_code', 'zip_code'])]
class Employer extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'status' => EmployerStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $employer): void {
            $employer->slug ??= Str::limit(Str::slug($employer->name), 200, '').'-'.Str::lower(Str::ulid());
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobListings(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_code');
    }

    public function zipCode(): BelongsTo
    {
        return $this->belongsTo(ZipCode::class, 'zip_code');
    }
}
