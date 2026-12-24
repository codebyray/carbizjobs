<?php

namespace App\Console\Commands;

use App\Actions\SyncJobFeed;
use App\Models\JobSource;
use App\Services\Feeds\FeedException;
use Illuminate\Console\Command;

class SyncPartnerJobs extends Command
{
    protected $signature = 'jobs:sync {source?} {--enable : Enable one configured source after a successful import} {--preview : Validate without writing} {--scheduled : Respect each provider’s automatic import setting}';

    protected $description = 'Refresh enabled automotive feeds or import a specified source';

    public function handle(SyncJobFeed $sync): int
    {
        $slug = $this->argument('source');
        if ($this->option('enable') && (! $slug || $this->option('preview'))) {
            $this->error('Specify one source when enabling a feed and omit --preview.');

            return self::FAILURE;
        }

        $sources = $slug ? [$slug] : JobSource::where('is_enabled', true)
            ->whereIn('slug', array_keys(array_filter(config('job-feeds'), fn ($feed) => $feed['driver'] !== 'live')))->pluck('slug')->all();
        $result = self::SUCCESS;
        foreach ($sources as $source) {
            if ($this->option('scheduled') && ! config("job-feeds.$source.scheduled", true)) {
                $this->info($source.' · manual sync only');

                continue;
            }
            try {
                $run = $sync->run($source, $this->option('enable'), $this->option('preview'));
                $this->info(sprintf('%s %s · %d eligible · %d skipped · %d withdrawn',
                    $source, $this->option('preview') ? 'preview' : 'synced', $run->imported, $run->skipped, $run->removed));
                foreach ($run->sample as $sample) {
                    $this->line(implode(' · ', array_filter($sample)));
                }
            } catch (FeedException $e) {
                $this->error($source.' · '.$e->getMessage());
                $result = self::FAILURE;
            }
        }

        return $result;
    }
}
