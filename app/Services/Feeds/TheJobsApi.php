<?php

namespace App\Services\Feeds;

use App\Models\JobSource;
use Carbon\CarbonImmutable;

final class TheJobsApi
{
    public function __construct(private FeedClient $client) {}

    public function fetch(JobSource $source, bool $preview): FeedBatch
    {
        $policy = $source->policy();
        $title = $policy->titleQuery();
        $api = new JobsApiClient($this->client, $source->slug, $policy->values);
        $limit = min((int) $policy->values['batch_limit'], $preview ? 10 : 500, $api->remaining());
        $until = now('UTC')->subMinutes(3)->startOfHour();
        if ($preview) {
            if (! $limit) {
                throw new FeedException('Record budget reached. Preview uses API credits.');
            }

            return new FeedBatch($api->page('active-ats', ['title' => $title, 'time_frame' => '7d', 'limit' => $limit, 'description_format' => 'text']));
        }

        $state = $source->sync_state ?? [];
        $expired = [];
        $today = now('UTC')->toDateString();
        if ($source->last_synced_at && ($state['expiry_day'] ?? null) !== $today) {
            $frame = ($state['expiry_day'] ?? null) === now('UTC')->subDay()->toDateString() ? '1d' : '1m';
            $ids = $api->page('expired-ats', ['time_frame' => $frame]);
            $known = array_fill_keys($source->externalJobs()->whereNull('withdrawn_at')->pluck('external_id')->all(), true);
            foreach ($ids as $id) {
                if (! is_int($id) || $id < 1) {
                    throw new FeedException('Invalid expiry list from The Jobs API.');
                }
                if (isset($known[$id])) {
                    $expired[] = (string) $id;
                }
            }
            unset($ids);
        }
        $state['expiry_day'] = $today;

        // Stable bounds and cursor survive a partial batch, pause, or interrupted schedule.
        $last = isset($state['through']) ? CarbonImmutable::parse($state['through']) : null;
        if ((isset($state['to']) && CarbonImmutable::parse($state['to'])->lt($until->subDays(30))) || $last?->lt($until->subDays(30))) {
            $last = null;
            $state = ['expiry_day' => $today];
        }
        if ($last && $last->gte($until)) {
            return new FeedBatch([], $state, $expired);
        }
        if (! $limit) {
            throw new FeedException('Record budget reached. Existing jobs will age out until imports resume.');
        }
        $state['to'] ??= $until->toIso8601String();
        $state['from'] ??= ($last ?? $until->subDay())->toIso8601String();
        $rows = [];
        while (count($rows) < $limit) {
            $modified = $state['modified'] ?? false;
            $size = min(100, $limit - count($rows), $api->remaining());
            if ($rows && (! $size || ! $api->canRequest())) {
                break;
            }
            if (! $size) {
                throw new FeedException('Record budget reached. Check the provider allowance.');
            }
            $query = [
                'title' => $title, 'description_format' => 'text', 'limit' => $size,
                'cursor' => $state['cursor'] ?? 0,
            ] + ($modified ? [
                'date_modified_gte' => $state['from'], 'date_modified_lt' => $state['to'],
                'date_created_lt' => $state['from'],
            ] : [
                'time_frame' => '6m', 'date_created_gte' => $state['from'], 'date_created_lt' => $state['to'],
            ]);
            $page = $api->page($modified ? 'modified-ats' : 'active-ats', $query);
            foreach ($page as $item) {
                if (! is_int($item['id'] ?? null) || $item['id'] <= ($state['cursor'] ?? 0)) {
                    throw new FeedException('Invalid or unordered page from The Jobs API.');
                }
                $state['cursor'] = $item['id'];
                $rows[] = $item;
            }
            // A page shortened by the remote plan limit is not the end of this window.
            if (count($page) < $size && ! $api->remaining()) {
                break;
            }
            if (count($page) === $size) {
                continue;
            }
            if (! $modified && $last) {
                $state['modified'] = true;
                $state['cursor'] = 0;

                continue;
            }
            $state = ['through' => $state['to'], 'expiry_day' => $today];
            break;
        }

        return new FeedBatch($rows, $state, $expired);
    }
}
