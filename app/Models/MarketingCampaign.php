<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class MarketingCampaign extends Model
{
    protected $fillable = ['name', 'slug'];

    protected $casts = ['active' => 'boolean'];

    public function links(): HasMany
    {
        return $this->hasMany(CampaignLink::class);
    }
}
