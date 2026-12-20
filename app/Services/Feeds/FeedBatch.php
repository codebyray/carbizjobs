<?php

namespace App\Services\Feeds;

final readonly class FeedBatch
{
    // Only a snapshot can withdraw jobs by omission.
    public function __construct(
        public array $rows,
        public ?array $checkpoint = null,
        public array $withdraw = [],
    ) {}
}
