<?php

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\ExternalJob;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\StripeCheckout;
use Illuminate\Console\Command;
use Throwable;

final class LaunchCheck extends Command
{
    protected $signature = 'jobs:launch-check';

    protected $description = 'Check production prerequisites without changing data or contacting external services';

    public function handle(): int
    {
        $url = rtrim(config('app.url'), '/');
        $domain = config('app.portal_domain');
        $host = parse_url($url, PHP_URL_HOST);
        $mailer = config('mail.default');
        $sender = config('mail.from.address');
        $queue = config('queue.default');
        $checks = [
            'Production environment, debug off and application key set' => app()->isProduction() && ! config('app.debug') && filled(config('app.key')),
            'Public HTTPS URL and matching portal domains' => $host && $url === 'https://'.$host
                && ! preg_match('/(^localhost$|\.(test|invalid|local)$)/i', $host)
                && (! $domain || ($domain === $host && config('fortify.domain') === 'app.'.$host && ltrim((string) config('session.domain'), '.') === $host)),
            'Secure HTTP-only session cookies' => config('session.secure') && config('session.http_only'),
            'Compiled assets without a Vite dev server marker' => is_file(public_path('build/manifest.json')) && ! is_file(public_path('hot')),
            'Persistent queue connection for scheduled email' => ! in_array(config('queue.connections.'.$queue.'.driver'), [null, 'sync', 'null', 'deferred', 'background'], true),
            'Mail transport and sender for account and job notifications' => ! in_array(config('mail.mailers.'.$mailer.'.transport'), [null, 'log', 'array'], true)
                && filter_var($sender, FILTER_VALIDATE_EMAIL) && ! preg_match('/(@example\.(org|net|com)|\.(test|invalid|local))$/i', $sender),
            'Checkout disabled or explicitly configured for live payments' => config('promotions.allow_live')
                ? StripeCheckout::live() && StripeCheckout::enabled()
                : ! str_starts_with((string) config('promotions.stripe_secret'), 'sk_test_'),
        ];

        try {
            $migrator = app('migrator');
            $checks['Database reachable and migrations applied'] = $migrator->repositoryExists()
                && ! array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $migrator->getRepository()->getRan());
            if ($checks['Database reachable and migrations applied']) {
                $checks['US states, ZIP coordinates and active job categories'] = State::count() >= 51
                    && ZipCode::whereNotNull('latitude')->whereNotNull('longitude')->exists()
                    && JobCategory::where('is_active', true)->exists();
                $checks['No demo accounts or sample listings'] = ! JobSource::whereSlug(DemoJobs::SOURCE)->exists()
                    && ! User::where('email', 'like', '%@carbizjobs.invalid')->exists()
                    && ! JobListing::where('apply_url', 'like', '%://carbizjobs.invalid/%')->exists()
                    && ! ExternalJob::where('apply_url', 'like', '%://carbizjobs.invalid/%')->exists();
                $checks['Verified administrator account'] = User::where('status', UserStatus::Active)->whereNotNull('email_verified_at')
                    ->whereHas('roles', fn ($q) => $q->where('name', 'admin'))->where('email', 'not like', '%@carbizjobs.invalid')->exists();
                $checks['Enabled providers configured and stored feeds fresh'] = JobSource::where('is_enabled', true)->where('slug', '!=', DemoJobs::SOURCE)->get()
                    ->every(fn (JobSource $source) => isset(config('job-feeds')[$source->slug]) && $source->ready()
                        && ($source->driver() === 'live' || $source->last_synced_at?->gt(now()->subHours(JobSource::MAX_AGE_HOURS))));
            }
        } catch (Throwable) {
            $checks['Database and launch data checks completed'] = false;
        }

        $failed = 0;
        foreach ($checks as $label => $ok) {
            if ($ok) {
                $this->info('[OK] '.$label);
            } else {
                $this->error('[CHECK] '.$label);
                $failed++;
            }
        }
        $this->line('Verify worker and scheduler processes, actual mail delivery and public DNS separately.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
