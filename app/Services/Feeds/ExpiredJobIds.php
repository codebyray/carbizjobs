<?php

namespace App\Services\Feeds;

use Psr\Http\Message\StreamInterface;

final class ExpiredJobIds
{
    private const CHUNK = 65536;

    /**
     * The provider sends one unpaginated array of positive integers for the whole country.
     * Decode complete groups at comma boundaries, keeping the partial ID for the next read.
     *
     * @param  list<string>  $known
     * @return list<string>
     */
    public static function matching(StreamInterface $stream, array $known): array
    {
        $wanted = array_fill_keys($known, true);
        $matches = [];
        $buffer = '';
        $first = true;
        $stream->rewind();

        do {
            $chunk = $stream->read(self::CHUNK);
            $last = $stream->eof();
            if ($chunk === '' && ! $last) {
                throw new FeedException('Could not read the expiry list from The Jobs API.');
            }
            $buffer .= $chunk;
            if ($last) {
                $group = $buffer;
            } elseif (($comma = strrpos($buffer, ',')) !== false) {
                $group = substr($buffer, 0, $comma).']';
                $buffer = '['.substr($buffer, $comma + 1);
            } elseif (strlen($buffer) <= self::CHUNK) {
                continue;
            } else {
                throw new FeedException('Invalid expiry list from The Jobs API.');
            }

            // Only an entirely empty list is valid. Reject leading or trailing commas.
            $ids = json_decode($group, false, 2);
            if (! is_array($ids) || (! $ids && ! ($first && $last))) {
                throw new FeedException('Invalid expiry list from The Jobs API.');
            }
            foreach ($ids as $id) {
                if (! is_int($id) || $id < 1) {
                    throw new FeedException('Invalid expiry list from The Jobs API.');
                }
                if (isset($wanted[$id])) {
                    $matches[] = (string) $id;
                    unset($wanted[$id]);
                }
            }
            $first = false;
        } while (! $last);

        return $matches;
    }
}
