<?php

namespace App\Services\Feeds;

use App\Models\EmployerFeed;
use App\Support\AutomotiveDetails;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

// Transport and mapping are separate from reconciliation so an ATS adapter can
// supply the same complete set of open positions keyed by stable requisition ID.
final class EmployerSnapshot
{
    public const LIMIT = 250;

    public function __construct(private FeedClient $client, private FeedAddress $address) {}

    public function read(EmployerFeed $feed): array
    {
        $rows = $this->client->partner(['url' => $feed->url, 'driver' => $feed->format], $this->address->options($feed->url));
        if (count($rows) > self::LIMIT) {
            throw new FeedException('Send at most '.self::LIMIT.' positions per feed.');
        }

        $mapper = new NormalizePartnerJob;
        $policy = new FeedPolicy($feed->format, []);
        $seen = $open = [];
        foreach ($rows as $index => $row) {
            try {
                if (! is_array($row) || ! is_string($row['id'] ?? null) || ! preg_match('/^[A-Za-z0-9._:-]{1,180}$/D', $row['id'])) {
                    throw new FeedException('A stable job ID is required.');
                }
                $id = strtolower($row['id']);
                if (isset($seen[$id])) {
                    throw new FeedException('Duplicate job ID.');
                }
                $seen[$id] = true;
                if (($row['status'] ?? null) === 'closed') {
                    continue;
                }
                if (array_key_exists('status', $row) && $row['status'] !== 'open') {
                    throw new FeedException('Status must be open or closed.');
                }
                if (($row['industry'] ?? '') !== 'automotive' || ($row['country'] ?? '') !== 'US') {
                    throw new FeedException('Only US automotive jobs are accepted.');
                }
                if (isset($row['company']) && $row['company'] !== $feed->employer->name) {
                    throw new FeedException('Company must match the approved profile.');
                }
                if (($row['workplace'] ?? 'onsite') !== 'remote' && ! filled($row['city'] ?? null)) {
                    throw new FeedException('A city is required for local positions.');
                }
                $row['company'] = $feed->employer->name;
                $data = $mapper->normalize($row, [$feed->application_host], $policy);
                if (! $data) {
                    continue;
                }
                if (! filled($data['title']) || Str::length($data['title']) > 150 || ! is_string($row['description'] ?? '')
                    || strlen($row['description'] ?? '') > 15000 || ! in_array($row['link_type'] ?? 'apply', ['apply', 'details'], true)) {
                    throw new FeedException('Check the title, description and application method.');
                }

                $details = Validator::make(AutomotiveDetails::input($row, '|'), AutomotiveDetails::rules());
                if ($details->fails()) {
                    throw new FeedException('Invalid feed field: '.$details->errors()->keys()[0].'.');
                }

                $open[$id] = [
                    // A full snapshot clears optional details removed by the employer.
                    ...array_replace(array_fill_keys(AutomotiveDetails::FIELDS, null), $details->validated()),
                    ...Arr::except($data, ['external_id', 'source_url', 'company_name', 'published_at', 'expires_at']),
                    'description' => trim(strip_tags($row['description'] ?? '')) ?: null,
                    'link_type' => $row['link_type'] ?? 'apply',
                    'feed_deadline' => $data['expires_at'],
                ];
            } catch (FeedException $exception) {
                throw new FeedException('Record '.($index + 1).'. '.$exception->getMessage());
            }
        }

        return $open;
    }
}
