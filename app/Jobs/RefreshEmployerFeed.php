<?php

namespace App\Jobs;

use App\Actions\SyncEmployerFeed;
use App\Models\PlatformSetting;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RefreshEmployerFeed implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public int $feedId, public int $revision, public string $trigger) {}

    public function uniqueId(): string
    {
        return $this->feedId.'-'.$this->revision;
    }

    public function handle(SyncEmployerFeed $sync): void
    {
        // Queue workers can outlive a change to posting or review settings.
        request()->attributes->remove(PlatformSetting::class);
        $sync->run($this->feedId, $this->revision, $this->trigger);
    }
}
