<?php

namespace App\Services\Feeds;

use App\Models\ProviderMonth;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;

final class JobsApiClient
{
    private ProviderMonth $usage;

    public function __construct(private FeedClient $client, private string $slug, private array $limits)
    {
        $this->usage = ProviderMonth::forProvider($slug);
        // A subscription period can span two calendar months.
        if (! $this->usage->requests && ! $this->usage->period_end) {
            $prior = ProviderMonth::where('slug', $slug)->where('month', '<', $this->usage->month)
                ->where('period_end', '>', now())->latest('month')->first();
            if ($prior) {
                $this->usage->forceFill($prior->only('period_end', 'requests_remaining', 'jobs_remaining'))->save();
            }
        }
    }

    public function remaining(): int
    {
        $usage = $this->usage;
        $local = $this->limits['monthly_records'] - $usage->records;

        return max(0, min($local, $usage->period_end?->isFuture() ? ($usage->jobs_remaining ?? $local) : $local));
    }

    public function canRequest(): bool
    {
        return $this->usage->requests < $this->limits['monthly_requests']
            && ! ($this->usage->period_end?->isFuture() && $this->usage->requests_remaining === 0);
    }

    private function request(string $endpoint, array $query): Response
    {
        $usage = $this->usage;
        $limit = $query['limit'] ?? 0;
        if (! $this->canRequest()) {
            throw new FeedException('Request budget reached. Check the provider allowance.');
        }
        if ($limit > $this->remaining()) {
            throw new FeedException('Record budget reached. Check the provider allowance.');
        }

        // The caller owns the source lock. Reserve before I/O so timeouts cannot overspend.
        $usage->requests++;
        $usage->records += $limit;
        $usage->save();
        $url = 'https://api.thejobsapi.com/v1/'.$endpoint.'?'.http_build_query(['country' => 'US'] + $query);
        $token = config('job-feeds')[$this->slug]['token'];
        $response = $endpoint === 'expired-ats'
            ? $this->client->request($url, $token, maxBytes: 256 * 1024 * 1024, timeout: 90)
            : $this->client->request($url, $token);
        foreach (['jobs', 'requests'] as $name) {
            $remaining = $response->header('x-'.$name.'-remaining');
            if (ctype_digit((string) $remaining)) {
                $usage->{$name.'_remaining'} = (int) $remaining;
            }
        }
        if ($reset = $response->header('x-period-end')) {
            $usage->period_end = CarbonImmutable::parse($reset)->utc();
        }
        if (! $response->ok()) {
            $usage->records -= $limit;
            $usage->save();
            throw new FeedException(match ($response->status()) {
                401,403 => 'The Jobs API rejected access. Check the key and US access.',
                402 => 'The Jobs API plan is inactive.',
                429 => 'The Jobs API usage limit was reached. Retry after the provider resets it.',
                default => 'The Jobs API returned HTTP '.$response->status().'.',
            });
        }

        return $response;
    }

    /** @return list<string> */
    public function expired(string $frame, array $known): array
    {
        $response = $this->request('expired-ats', ['time_frame' => $frame]);
        $this->usage->save();

        return ExpiredJobIds::matching($response->toPsrResponse()->getBody(), $known);
    }

    public function page(string $endpoint, array $query): array
    {
        $limit = $query['limit'];
        $response = $this->request($endpoint, $query);
        $rows = $response->json();
        if (! is_array($rows) || ! array_is_list($rows) || ! str_starts_with(ltrim($response->body()), '[')
            || count($rows) > $limit) {
            throw new FeedException('Unexpected response from The Jobs API.');
        }
        $this->usage->records -= $limit - count($rows);
        $this->usage->save();

        return $rows;
    }
}
