<?php

namespace App\Services;

use App\Rules\PublicWebLink;
use App\Services\Feeds\FeedAddress;
use App\Services\Feeds\FeedException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class ApplicationLinkCheck
{
    public function __construct(private FeedAddress $address) {}

    /** @return array{string, ?int} */
    public function inspect(string $url): array
    {
        if (! extension_loaded('curl')) {
            return ['unverified', null];
        }
        try {
            for ($hop = 0; $hop < 4; $hop++) {
                if (Validator::make(['url' => $url], ['url' => new PublicWebLink])->fails()) {
                    break;
                }
                $uri = new Uri($url);
                $port = $uri->getScheme() === 'https' ? 443 : 80;
                if ($uri->getPort() !== null || $uri->getUserInfo() !== '' || str_ends_with($uri->getHost(), '.')) {
                    break;
                }

                // Check and pin each public destination independently. Do not send credentials or read a page body.
                $response = Http::withOptions($this->address->pinnedHost($uri->getHost(), $port))
                    ->withoutRedirecting()->connectTimeout(3)->timeout(6)
                    ->withUserAgent('CarBusinessJobs-LinkCheck/1.0')->head((string) $uri->withFragment(''));
                $status = $response->status();
                if ($response->successful()) {
                    return ['healthy', $status];
                }
                if (in_array($status, [404, 410], true)) {
                    return ['broken', $status];
                }
                if (! in_array($status, [301, 302, 303, 307, 308], true) || ! $response->header('Location')) {
                    return ['unverified', $status];
                }

                $next = UriResolver::resolve($uri, new Uri($response->header('Location')));
                if ($port === 443 && $next->getScheme() !== 'https') {
                    break;
                }
                $url = (string) $next;
            }
        } catch (ConnectionException|FeedException|InvalidArgumentException) {
            // A timeout, blocked request or malformed redirect cannot prove the job is gone.
        }

        return ['unverified', null];
    }
}
