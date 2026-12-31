<?php

namespace App\Services\Feeds;

use App\Rules\PublicWebLink;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class FeedClient
{
    public function request(string $url, ?string $token = null, bool $xml = false, int $maxBytes = 8388608, int $timeout = 20, array $options = []): Response
    {
        if (! str_starts_with($url, 'https://') || Validator::make(['url' => $url], ['url' => new PublicWebLink])->fails()) {
            throw new FeedException('A public HTTPS feed URL is required.');
        }

        $tooLarge = false;
        $sizeError = 'Feed exceeds the response size limit of '.number_format($maxBytes).' bytes.';
        $request = Http::accept($xml ? 'application/xml' : 'application/json')->withUserAgent('CarBusinessJobs/1.0')
            ->withOptions($options)->withoutRedirecting()->connectTimeout(5)->timeout($timeout)
            ->withOptions(['progress' => static function ($size, $downloaded) use ($maxBytes, &$tooLarge) {
                if (max($size, $downloaded) > $maxBytes) {
                    $tooLarge = true;
                    throw new FeedException('Feed exceeds the response size limit.');
                }
            }]);
        if (filled($token)) {
            $request->withToken($token);
        }

        try {
            $response = $request->get($url);
        } catch (Throwable) {
            // Guzzle can wrap exceptions thrown by the progress callback.
            throw new FeedException($tooLarge ? $sizeError : 'Could not download the feed. Check connectivity and retry.');
        }

        // Inspect the decoded temporary stream without materializing a large response.
        $size = $response->toPsrResponse()->getBody()->getSize();
        if ($size === null) {
            throw new FeedException('Could not verify the feed response size.');
        }
        if ($size > $maxBytes) {
            throw new FeedException($sizeError);
        }

        return $response;
    }

    public function get(string $url, ?string $token = null, bool $xml = false, array $options = []): array
    {
        $response = $this->request($url, $token, $xml, options: $options);
        if (! $response->ok()) {
            throw new FeedException('Feed returned HTTP '.$response->status().'.');
        }
        $payload = $xml ? $this->parseXml($response->body()) : $response->json();
        // An empty JSON object must never be treated as a complete empty array.
        if (! $xml && isset($payload['jobs']) && ! is_array($response->object()->jobs ?? null)) {
            throw new FeedException('Expected an array of jobs.');
        }
        if (! is_array($payload)) {
            throw new FeedException('Expected a JSON feed.');
        }

        return $payload;
    }

    private function parseXml(string $body): array
    {
        if (str_contains($body, '<!DOCTYPE') || str_contains($body, "\0")) {
            throw new FeedException('Only plain UTF-8 XML without a DTD is supported.');
        }
        $root = @simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0));
        if ($root === false || $root->getName() !== 'jobs' || ! ctype_digit((string) $root['count'])
            || trim((string) $root) !== '' || $root->getDocNamespaces(true) || count($root->children()) !== count($root->job)) {
            throw new FeedException('Invalid XML jobs document.');
        }
        $jobs = [];
        foreach ($root->job as $item) {
            $row = [];
            foreach ($item->children() as $field => $value) {
                if (isset($row[$field]) || ($field !== 'eligible_states' && $value->count())) {
                    throw new FeedException('Invalid or repeated XML job field.');
                }
                if ($field === 'eligible_states') {
                    if ($value->count() !== count($value->state)) {
                        throw new FeedException('Invalid remote eligibility.');
                    }
                    $row[$field] = [];
                    foreach ($value->state as $state) {
                        $row[$field][] = trim((string) $state);
                    }
                } else {
                    $row[$field] = trim((string) $value);
                }
            }
            $jobs[] = $row;
        }

        return ['complete' => (string) $root['complete'] === 'true', 'count' => (int) $root['count'], 'jobs' => $jobs];
    }

    public function partner(array $config, array $options = []): array
    {
        $feed = $this->get($config['url'], $config['token'] ?? null, $config['driver'] === 'xml', $options);
        $jobs = $feed['jobs'] ?? null;
        if (($feed['complete'] ?? null) !== true || ! is_array($jobs) || ! array_is_list($jobs)
            || ($feed['count'] ?? null) !== count($jobs) || count($jobs) > 2500) {
            throw new FeedException('Expected a complete snapshot of at most 2,500 jobs with a matching count.');
        }

        return $jobs;
    }
}
