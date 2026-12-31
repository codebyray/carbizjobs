<?php

namespace App\Support;

use App\Models\State;
use App\Models\ZipCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class JobLocation
{
    public const DISTANCES = [0, 5, 10, 25, 50, 100];

    public const ANY = 'any';

    public const JOB_DISTANCES = [...self::DISTANCES, self::ANY];

    public const DEFAULT_MILES = '25';

    private const EARTH_MILES = 3958.8;

    private ?string $state = null;

    private ?string $city = null;

    private ?string $zip = null;

    private array $aliases = [];

    private ?Builder $nearby = null;

    private ?Builder $distances = null;

    private ?array $nearbyCodes = null;

    private ?Builder $places = null;

    private ?array $market = null;

    private ?int $miles = null;

    public string $summary = '';

    public ?string $hint = null;

    public static function jobRadius(string $radius): string
    {
        return in_array($radius, array_map('strval', self::JOB_DISTANCES), true) ? $radius : self::DEFAULT_MILES;
    }

    public static function radiusLabel(int|string $miles, string $exact = 'Exact'): string
    {
        return match ((string) $miles) {
            self::ANY => 'Any distance',
            '0' => $exact,
            default => $miles.' miles',
        };
    }

    public function __construct(string $input, string $radius)
    {
        $input = trim(mb_substr($input, 0, 100));
        if ($input === '') {
            return;
        }

        $this->miles = $radius === self::ANY ? null : (int) self::jobRadius($radius);
        $this->summary = 'in '.$input;
        if (preg_match('/^\d{5}$/', $input)) {
            $this->zip = $input;
            $places = ZipCode::whereKey($input);
        } else {
            $this->state = self::stateCode($input);
            if ($this->state) {
                $this->market = [$this->state, ''];

                return;
            }

            [$city, $region] = self::splitCity($input);
            $this->city = mb_strtolower($city);
            $this->state = $region;
            $this->aliases = JobReferenceData::aliases()[$this->city] ?? [];
            $places = ZipCode::where(function ($query) {
                $query->whereRaw('lower(city) = ?', [$this->city])->orWhereIn('code', $this->aliases);
            })->when($region, fn ($query) => $query->where('state_code', $region));
        }

        $this->places = clone $places;
        if ($this->miles === 0) {
            return;
        }

        if ($this->unlimited()) {
            $this->summary = 'Any distance from '.$input;
        }

        // Never average two cities with the same name across state lines.
        $centers = $places->whereNotNull('latitude')->whereNotNull('longitude')
            ->selectRaw('state_code, min(city) as primary_city, avg(latitude) as lat, avg(longitude) as lng')
            ->groupBy('state_code')->limit(2)->get();

        if ($centers->count() !== 1) {
            if ($this->unlimited()) {
                $this->hint = 'Showing jobs at any distance. Enter a ZIP code or city and state to see mileage.';

                return;
            }
            $this->hint = $centers->isEmpty()
                ? 'Showing exact matches only. Try a nearby ZIP code to search by distance.'
                : 'This city is in more than one state. Add a state or ZIP code to search nearby.';

            return;
        }

        $center = $centers->first();
        $this->state = $center->state_code;
        $this->market = [$center->state_code, $center->primary_city];
        // A city-only opening can match a ZIP's city without inventing a distance.
        $this->city ??= mb_strtolower($center->primary_city);
        $this->nearby = $this->nearbyZips($center->lat, $center->lng);
        if (! $this->unlimited()) {
            $this->summary = "within {$this->miles} miles of {$input}";
        }
    }

    // State-only searches are eligibility filters. City and ZIP inputs can be distance origins only.
    public function unlimited(): bool
    {
        return $this->miles === null && $this->places !== null;
    }

    /** Return only directory values, including for exact ZIP and alias searches. */
    public function market(): ?array
    {
        if ($this->unlimited()) {
            return null;
        }
        if ($this->market || ! $this->places) {
            return $this->market;
        }

        $cities = (clone $this->places)->select('state_code', 'city')->distinct()->limit(2)->get();

        return $cities->count() === 1 ? [$cities->first()->state_code, $cities->first()->city] : null;
    }

    public function hasDistance(): bool
    {
        return $this->nearby !== null;
    }

    // A comparison uses the same origin as search, without limiting the selected jobs to a radius.
    public function distancesFor(array $zips): array
    {
        if (! $this->distances || ! $zips) {
            return [];
        }

        return (clone $this->distances)->whereIn('code', $zips)
            ->whereNotNull('latitude')->whereNotNull('longitude')->get()->pluck('distance_miles', 'code')->all();
    }

    /** Match a fixed campus against the same origin as job results. Batch ZIP distances with distancesFor(). */
    public function matchesCampus(string $city, string $state, string $zip, array $distances): bool
    {
        if ($this->hasDistance()) {
            return isset($distances[$zip]) && $distances[$zip] <= $this->miles;
        }
        if ($this->zip !== null) {
            return $zip === $this->zip;
        }

        return (! $this->state || $state === $this->state)
            && ($this->city === null || mb_strtolower($city) === $this->city || in_array($zip, $this->aliases, true));
    }

    public function apply(Builder $jobs): void
    {
        if ($this->unlimited()) {
            return;
        }
        if ($this->nearby) {
            // Filter using ZIP indexes before adding distances to the results.
            $codes = DB::query()->fromSub($this->nearby, 'nearby')->select('code')
                ->whereRaw('distance_miles <= CAST(? AS DECIMAL(10,4))', [$this->miles]);
            // MySQL can turn the OR below into a dependent ZIP lookup for each job.
            // Bind ordinary markets once per search, leaving dense regions in SQL.
            if ($jobs->getConnection()->getDriverName() === 'mysql') {
                $this->nearbyCodes ??= (clone $codes)->limit(501)->pluck('code')->all();
                if (count($this->nearbyCodes) <= 500) {
                    $codes = $this->nearbyCodes;
                }
            }
            $jobs->where(function (Builder $query) use ($codes) {
                $query->whereIn('zip_code', $codes)
                    ->orWhere(fn ($q) => $q->whereNull('zip_code')->where('state_code', $this->state)
                        ->whereRaw('lower(city) = ?', [$this->city]));
            });
        } elseif ($this->zip !== null) {
            $jobs->where('zip_code', $this->zip);
        } elseif ($this->city !== null) {
            $jobs->where(fn ($q) => $q->whereRaw('lower(city) = ?', [$this->city])->orWhereIn('zip_code', $this->aliases))
                ->when($this->state, fn ($q, $state) => $q->where('state_code', $state));
        } elseif ($this->state) {
            self::inStates($jobs, [$this->state]);
        }
    }

    public static function inStates(Builder $jobs, array $states): void
    {
        $jobs->where(fn ($q) => $q->where(fn ($local) => $local->where('workplace', '!=', 'remote')->whereIn('state_code', $states))
            ->orWhere(fn ($remote) => $remote->where('workplace', 'remote')
                ->where(function ($areas) use ($states) {
                    $areas->whereNull('eligible_states');
                    foreach ($states as $state) {
                        $areas->orWhereJsonContains('eligible_states', $state);
                    }
                })));
    }

    private static function stateCode(string $value): ?string
    {
        return State::where('code', strtoupper($value))
            ->orWhereRaw('lower(name) = ?', [strtolower($value)])->value('code');
    }

    private static function splitCity(string $input): array
    {
        if (str_contains($input, ',')) {
            [$city, $region] = array_map('trim', explode(',', $input, 2));

            return [$city, $region === '' ? null : (self::stateCode($region) ?? strtoupper($region))];
        }

        if (preg_match('/^(.+)\s+([a-z]{2})$/i', $input, $match) && $code = self::stateCode($match[2])) {
            return [trim($match[1]), $code];
        }

        return [$input, null];
    }

    public function includeDistance(Builder $jobs): void
    {
        if ($this->nearby) {
            $jobs->leftJoinSub($this->nearby, 'nearby', 'nearby.code', '=', 'zip_code')
                ->addSelect('nearby.distance_miles');
        }
    }

    public static function suggestions(string $term): array
    {
        $term = trim(mb_substr($term, 0, 100));
        if (mb_strlen($term) < 2 || ! preg_match("/^[\p{L}0-9 .,’'-]+$/u", $term)) {
            return [];
        }

        if (ctype_digit($term)) {
            return ZipCode::where('code', 'like', $term.'%')->orderBy('code')->limit(6)->get()
                ->map(fn ($zip) => ['value' => $zip->code, 'label' => "$zip->code · $zip->city, $zip->state_code"])->all();
        }

        [$city, $region] = self::splitCity($term);
        $city = mb_strtolower($city);
        $states = State::whereRaw('lower(name) like ?', [mb_strtolower($term).'%'])
            ->orWhere('code', strtoupper($term))->orderBy('name')->limit(3)->pluck('name');
        $cities = ZipCode::whereRaw('lower(city) like ?', [$city.'%'])
            ->when($region, fn ($q) => $q->where('state_code', $region))
            ->groupBy('city', 'state_code')->orderByRaw('lower(city) = ? desc', [$city])
            ->orderByDesc('zip_count')->orderBy('city')->orderBy('state_code')
            ->selectRaw('city, state_code, count(*) as zip_count')->limit(6)->get()
            ->map(fn ($zip) => "$zip->city, $zip->state_code");

        return $states->concat($cities)->take(6)
            ->map(fn ($name) => ['label' => $name, 'value' => $name])->all();
    }

    private function nearbyZips(float $lat, float $lng): Builder
    {
        $cosLat = cos(deg2rad($lat));

        $this->distances = ZipCode::select('code')->selectRaw(
            '? * ASIN(SQRT(POWER(SIN(RADIANS(latitude - ?) / 2), 2)
                + ? * COS(RADIANS(latitude)) * POWER(SIN(RADIANS(longitude - ?) / 2), 2))) AS distance_miles',
            [2 * self::EARTH_MILES, $lat, $cosLat, $lng]
        );

        if ($this->unlimited()) {
            return clone $this->distances;
        }

        // Limit the ZIP scan by bounding box for finite searches.
        $angle = $this->miles / self::EARTH_MILES;
        $delta = rad2deg($angle);
        $width = rad2deg(asin(sin($angle) / $cosLat));

        return (clone $this->distances)->whereBetween('latitude', [$lat - $delta, $lat + $delta])
            ->whereBetween('longitude', [$lng - $width, $lng + $width]);
    }
}
