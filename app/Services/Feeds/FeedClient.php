<?php

namespace App\Services\Feeds;

use App\Rules\PublicWebLink;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class FeedClient
{
    public function get(string $url, ?string $token = null): array
    {
        if (! str_starts_with($url, 'https://') || Validator::make(['url' => $url], ['url' => new PublicWebLink])->fails()) {
            throw new FeedException('A public HTTPS feed URL is required.');
        }

        $request = Http::acceptJson()->withUserAgent('CarBusinessJobs/1.0')
            ->withoutRedirecting()->connectTimeout(5)->timeout(20)
            ->withOptions(['progress' => static function ($size, $downloaded) {
                if (max($size, $downloaded) > 8 * 1024 * 1024) {
                    throw new FeedException('Feed exceeds 8 MB per page.');
                }
            }]);
        if (filled($token)) {
            $request->withToken($token);
        }

        try {
            $response = $request->get($url);
        } catch (Throwable) {
            throw new FeedException('Could not download the feed. Check connectivity and the response size.');
        }

        if (! $response->ok()) {
            throw new FeedException('Feed returned HTTP '.$response->status().'.');
        }
        $payload = $response->json();
        if (! is_array($payload)) {
            throw new FeedException('Expected a JSON feed.');
        }

        return $payload;
    }

    public function partner(array $config): array
    {
        $feed = $this->get($config['url'], $config['token'] ?? null);
        $jobs = $feed['jobs'] ?? null;
        if (($feed['complete'] ?? null) !== true || ! is_array($jobs) || ! array_is_list($jobs)
            || ($feed['count'] ?? null) !== count($jobs) || count($jobs) > 2500) {
            throw new FeedException('Expected a complete snapshot of at most 2,500 jobs with a matching count.');
        }

        return $jobs;
    }
}
