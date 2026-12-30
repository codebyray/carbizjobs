<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CampaignLink extends Model
{
    public const DESTINATIONS = [
        'home' => 'Home', 'jobs.index' => 'Find jobs', 'jobs.locations' => 'Jobs by location', 'companies.index' => 'Companies',
        'employers' => 'For employers', 'pricing' => 'Pricing', 'candidates.index' => 'Find candidates',
        'early-access' => 'Early access',
    ];

    public const TAGS = ['source' => 50, 'medium' => 50, 'content' => 80, 'term' => 80];

    public const FORMAT = '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D';

    protected $fillable = ['destination', 'source', 'medium', 'content', 'term'];

    public static function destinations(): array
    {
        $pages = self::DESTINATIONS;
        if (! PlatformSetting::option('candidate_directory')) {
            unset($pages['candidates.index']);
        }

        return $pages;
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }

    public function url(): string
    {
        $query = ['utm_campaign' => $this->campaign->slug];
        foreach (self::TAGS as $key => $length) {
            if ($this->$key !== '') {
                $query['utm_'.$key] = $this->$key;
            }
        }

        return route($this->destination, $query);
    }
}
