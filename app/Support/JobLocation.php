<?php

namespace App\Support;

use App\Models\State;
use App\Models\ZipCode;
use Illuminate\Database\Eloquent\Builder;

final class JobLocation
{
    public const DISTANCES = [0, 5, 10, 25, 50, 100];

    public const DEFAULT_MILES = '25';

    private const EARTH_MILES = 3958.8;

    private ?string $state = null;

    private ?string $city = null;

    private ?array $zips = null;

    public string $summary = '';

    public ?string $hint = null;

    public function __construct(string $input, string $radius)
    {
        $input = trim(mb_substr($input, 0, 100));
        if ($input === '') {
            return;
        }

        $miles = in_array($radius, array_map('strval', self::DISTANCES), true) ? (int) $radius : (int) self::DEFAULT_MILES;
        $this->summary = 'in '.$input;
        if (preg_match('/^\d{5}$/', $input)) {
            $this->zips = [$input];
            $places = ZipCode::whereKey($input);
        } else {
            $this->state = $this->stateCode($input);
            if ($this->state) {
                return;
            }

            [$city, $region] = array_pad(array_map('trim', explode(',', $input, 2)), 2, null);
            $this->city = $city;
            $this->state = $region ? ($this->stateCode($region) ?? strtoupper($region)) : null;
            $places = ZipCode::whereRaw('lower(city) = ?', [mb_strtolower($city)])
                ->when($this->state, fn ($query, $state) => $query->where('state_code', $state));
        }

        if (! $miles) {
            return;
        }

        // Use one center per city and state. Never average two cities with the same name.
        $centers = $places->whereNotNull('latitude')->whereNotNull('longitude')
            ->selectRaw('state_code, avg(latitude) as lat, avg(longitude) as lng')
            ->groupBy('state_code')->limit(2)->get();

        if ($centers->count() !== 1) {
            $this->hint = $centers->isEmpty()
                ? 'Showing exact matches only. Try a nearby ZIP code to search by distance.'
                : 'This city is in more than one state. Add a state or ZIP code to search nearby.';

            return;
        }

        $center = $centers->first();
        $this->state = $center->state_code;
        $this->zips = $this->nearbyZips($center->lat, $center->lng, $miles);
        $this->summary = "within {$miles} miles of {$input}";
    }

    public function apply(Builder $jobs): void
    {
        if ($this->zips !== null) {
            $jobs->where(function (Builder $query) {
                $query->whereIn('zip_code', $this->zips);
                if ($this->city !== null) {
                    $query->orWhere(fn ($q) => $q->whereNull('zip_code')->where('state_code', $this->state)
                        ->whereRaw('lower(city) = ?', [mb_strtolower($this->city)]));
                }
            });
        } elseif ($this->city !== null) {
            $jobs->whereRaw('lower(city) = ?', [mb_strtolower($this->city)])
                ->when($this->state, fn ($q, $state) => $q->where('state_code', $state));
        } elseif ($this->state) {
            $jobs->where(fn ($q) => $q->where(fn ($local) => $local->where('workplace', '!=', 'remote')->where('state_code', $this->state))
                ->orWhere(fn ($remote) => $remote->where('workplace', 'remote')
                    ->where(fn ($areas) => $areas->whereNull('eligible_states')->orWhereJsonContains('eligible_states', $this->state))));
        }
    }

    private function stateCode(string $value): ?string
    {
        return State::where('code', strtoupper($value))
            ->orWhereRaw('lower(name) = ?', [strtolower($value)])->value('code');
    }

    private function nearbyZips(float $lat, float $lng, int $miles): array
    {
        // Use the latitude index first, then the haversine formula for straight-line distance.
        $angle = $miles / self::EARTH_MILES;
        $delta = rad2deg($angle);
        $cosLat = cos(deg2rad($lat));
        $width = rad2deg(asin(sin($angle) / $cosLat));
        $limit = sin($angle / 2) ** 2;

        return ZipCode::query()->toBase()
            ->whereBetween('latitude', [$lat - $delta, $lat + $delta])
            ->whereBetween('longitude', [$lng - $width, $lng + $width])
            ->get(['code', 'latitude', 'longitude'])
            ->filter(fn ($zip) => sin(deg2rad($zip->latitude - $lat) / 2) ** 2
                + $cosLat * cos(deg2rad($zip->latitude)) * sin(deg2rad($zip->longitude - $lng) / 2) ** 2 <= $limit)
            ->pluck('code')->all();
    }
}
