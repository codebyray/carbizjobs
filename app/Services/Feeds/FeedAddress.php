<?php

namespace App\Services\Feeds;

use App\Rules\PublicWebLink;
use Illuminate\Support\Facades\Validator;

class FeedAddress
{
    public static function valid(string $url): bool
    {
        return preg_match('~^https://[A-Za-z0-9.-]+(?:/[A-Za-z0-9._/\~-]*)?$~D', $url)
            && Validator::make(['url' => $url], ['url' => new PublicWebLink])->passes();
    }

    // Use the address that was checked, even if a publisher changes DNS during a download.
    public function options(string $url): array
    {
        if (! self::valid($url) || ! extension_loaded('curl')) {
            throw new FeedException('A public HTTPS feed and cURL are required.');
        }

        return $this->pinnedHost(strtolower(parse_url($url, PHP_URL_HOST)), 443);
    }

    public function pinnedHost(string $host, int $port): array
    {
        $addresses = $this->resolve($host);
        if (! $addresses) {
            throw new FeedException('Could not resolve the feed host.');
        }
        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                throw new FeedException('The feed must resolve to public addresses.');
            }
        }

        return ['proxy' => '', 'curl' => [
            CURLOPT_PROXY => '', CURLOPT_RESOLVE => ["$host:$port:".$addresses[0]],
            CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true,
        ]];
    }

    protected function resolve(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }
}
