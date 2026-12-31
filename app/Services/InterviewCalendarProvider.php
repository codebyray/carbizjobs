<?php

namespace App\Services;

use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

final class InterviewCalendarProvider
{
    public const NAMES = ['google' => 'Google Calendar', 'microsoft' => 'Microsoft Outlook'];

    public const UNAVAILABLE = 'We couldn’t check a connected calendar. Try again shortly. If this continues, review your calendar connections under Availability.';

    private const MICROSOFT = 'https://login.microsoftonline.com/common/oauth2/v2.0/';

    public static function configured(string $provider): bool
    {
        return isset(self::NAMES[$provider]) && filled(config("services.calendars.$provider.client_id"))
            && filled(config("services.calendars.$provider.client_secret"));
    }

    private static function callback(string $provider): string
    {
        return route('interviews.calendars.callback', $provider);
    }

    public static function authorization(string $provider, string $state, string $verifier): string
    {
        $google = $provider === 'google';
        $url = $google ? 'https://accounts.google.com/o/oauth2/v2/auth' : self::MICROSOFT.'authorize';

        return $url.'?'.http_build_query([
            'client_id' => config("services.calendars.$provider.client_id"),
            'response_type' => 'code',
            'redirect_uri' => self::callback($provider),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'scope' => $google ? 'https://www.googleapis.com/auth/calendar.freebusy' : 'offline_access https://graph.microsoft.com/Calendars.ReadBasic',
        ] + ($google ? ['access_type' => 'offline', 'prompt' => 'consent'] : ['prompt' => 'select_account']), '', '&', PHP_QUERY_RFC3986);
    }

    private static function client(): PendingRequest
    {
        return Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(5);
    }

    private static function tokens(string $provider, array $grant): array
    {
        $url = $provider === 'google' ? 'https://oauth2.googleapis.com/token' : self::MICROSOFT.'token';
        $response = self::client()->asForm()->post($url, $grant + config("services.calendars.$provider"));
        $access = $response->json('access_token');
        $refresh = $response->json('refresh_token', $grant['refresh_token'] ?? null);
        $seconds = $response->json('expires_in');
        if (! $response->ok() || ! is_string($access) || blank($access) || ! is_string($refresh) || blank($refresh)
            || ! is_numeric($seconds) || $seconds <= 0) {
            throw new \UnexpectedValueException;
        }

        return ['access_token' => $access, 'refresh_token' => $refresh, 'expires_at' => now()->addSeconds((int) $seconds)];
    }

    public static function exchange(string $provider, string $code, string $verifier): array
    {
        try {
            $tokens = self::tokens($provider, [
                'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier,
                'redirect_uri' => self::callback($provider),
            ]);
            // Verify the grant actually allows availability checks before replacing an existing connection.
            $start = CarbonImmutable::now('UTC');
            self::query($provider, $tokens['access_token'], $start, $start->addDay());

            return $tokens;
        } catch (Throwable) {
            throw ValidationException::withMessages(['calendar' => 'Calendar connection failed. Check calendar permissions and try again.']);
        }
    }

    private static function access(CalendarConnection $connection): string
    {
        if ($connection->expires_at->gt(now()->addMinute())) {
            return $connection->access_token;
        }

        return Cache::lock('calendar-refresh:'.$connection->id, 12)->block(6, function () use ($connection) {
            $connection->refresh();
            if ($connection->expires_at->lte(now()->addMinute())) {
                $connection->forceFill(self::tokens($connection->provider, [
                    'grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token,
                ]))->saveOrFail();
            }

            return $connection->access_token;
        });
    }

    public static function busy(CalendarConnection $connection, array $windows, ?int $deadline = null): array
    {
        try {
            if (! self::configured($connection->provider)) {
                throw new \UnexpectedValueException;
            }
            $token = self::access($connection);
            $busy = [];
            foreach ($windows as [$from, $until]) {
                if ($deadline && hrtime(true) >= $deadline) {
                    throw new \RuntimeException;
                }
                array_push($busy, ...self::query($connection->provider, $token, $from, $until));
            }
        } catch (Throwable) {
            // Provider responses and transport exceptions can contain private data.
            $connection->forceFill(['failed_at' => now()])->save();
            throw ValidationException::withMessages(['calendar' => self::UNAVAILABLE]);
        }
        $connection->forceFill(['checked_at' => now(), 'failed_at' => null])->save();

        return $busy;
    }

    private static function query(string $provider, string $token, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $client = self::client()->withToken($token);
        $google = $provider === 'google';
        if ($google) {
            $response = $client->post('https://www.googleapis.com/calendar/v3/freeBusy', [
                'timeMin' => $from->toIso8601ZuluString(), 'timeMax' => $until->toIso8601ZuluString(),
                'timeZone' => 'UTC', 'items' => [['id' => 'primary']],
            ]);
            $calendar = $response->object()->calendars->primary ?? null;
            $rows = empty($calendar->errors) ? ($calendar->busy ?? null) : null;
        } else {
            $response = $client->withHeaders(['Prefer' => 'outlook.timezone="UTC"'])
                ->get('https://graph.microsoft.com/v1.0/me/calendar/calendarView', [
                    'startDateTime' => $from->toIso8601ZuluString(), 'endDateTime' => $until->toIso8601ZuluString(),
                    '$select' => 'start,end,showAs,isCancelled', '$top' => 1000,
                ]);
            // Never follow pagination URLs with a bearer token or treat a partial response as free.
            $page = $response->object();
            $rows = isset($page->{'@odata.nextLink'}) ? null : ($page->value ?? null);
        }
        if (! $response->ok() || ! is_array($rows)) {
            throw new \UnexpectedValueException;
        }

        $busy = [];
        foreach ($rows as $row) {
            if (! $google && (($row->isCancelled ?? false) === true || ($row->showAs ?? null) === 'free')) {
                continue;
            }
            $start = self::instant($row->start ?? null, $google);
            $end = self::instant($row->end ?? null, $google);
            if ($start->gte($end)) {
                throw new \UnexpectedValueException;
            }
            $busy[] = [$start, $end];
        }

        return $busy;
    }

    private static function instant(mixed $value, bool $google): CarbonImmutable
    {
        if (! $google) {
            if (($value->timeZone ?? null) !== 'UTC') {
                throw new \UnexpectedValueException;
            }
            $value = $value->dateTime ?? null;
        }
        $zone = $google ? '(?:Z|[+-]\d\d:\d\d)' : 'Z?';
        if (! is_string($value) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?'.$zone.'$/D', $value)) {
            throw new \UnexpectedValueException;
        }
        $date = CarbonImmutable::parse($value, 'UTC');
        if (($date::getLastErrors()['warning_count'] ?? 0) > 0) {
            throw new \UnexpectedValueException;
        }

        return $date->utc();
    }
}
