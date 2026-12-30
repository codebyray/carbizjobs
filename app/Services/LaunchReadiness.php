<?php

namespace App\Services;

use App\Console\Commands\DemoJobs;
use App\Enums\UserStatus;
use App\Models\ExternalJob;
use App\Models\HelpArticle;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Support\JobPosting;
use App\Support\PublicInformation;
use Illuminate\Support\Facades\Route;
use Throwable;

final class LaunchReadiness
{
    /** Return fixed labels and remediation steps only. Never expose configuration values or exceptions. */
    public function report(): array
    {
        $checks = [];
        $check = function (string $id, string $group, string $label, bool $passed, string $action, bool $required = true) use (&$checks) {
            $status = $passed ? 'passed' : ($required ? 'blocked' : 'review');
            $checks[$id] = compact('group', 'label', 'status') + ['action' => $passed ? null : $action];
        };

        $release = 'Deployment';
        $check('environment', $release, 'Production environment, debug off and application key set',
            app()->isProduction() && ! config('app.debug') && filled(config('app.key')),
            'Set production mode, disable debug output and load the persistent application key.');
        $check('domains', $release, 'Public HTTPS URL and matching portal domains', $this->domains(),
            'Check APP_URL, the portal domain, session scope and cached routes for all three hosts.');
        $check('cookies', $release, 'Secure HTTP-only session cookies', config('session.secure') && config('session.http_only'),
            'Enable secure HTTP-only cookies and serve every host over HTTPS.');
        $check('cache', $release, 'Configuration and routes cached', app()->configurationIsCached() && app()->routesAreCached(),
            'Build the configuration and route caches in the target release.');
        $check('assets', $release, 'Compiled site and portal assets', $this->assets(),
            'Build all Vite entries, deploy the entire public/build directory and exclude public/hot.');
        $check('storage', $release, 'Public uploads linked and private uploads isolated', $this->storage(),
            'Check the storage link, private disk and write access for the application user.');

        $services = 'Background services';
        $queue = config('queue.connections.redis');
        $worker = config('horizon.defaults.carbizjobs');
        $check('queues', $services, 'Horizon queues and retry interval', config('queue.default') === 'redis'
            && $queue['queue'] !== $queue['alerts_queue'] && filled($queue['queue']) && filled($queue['alerts_queue'])
            && ! array_diff([$queue['queue'], $queue['alerts_queue']], $worker['queue'])
            && $queue['retry_after'] > $worker['timeout'],
            'Use separate Redis queues for alerts and default work. Set retry_after above the Horizon timeout.');
        $check('persistence', $services, 'Persistent sessions and shared cache',
            in_array(config('session.driver'), ['redis', 'database'], true) && in_array(config('cache.default'), ['redis', 'database'], true),
            'Use Redis or database storage for sessions and cache.');
        $check('mail', $services, 'Mail transport and sender for account and job notifications', $this->mail(),
            'Configure a delivery transport and verified sender, then check an authorized mailbox.');
        $check('payments', $services, 'Checkout disabled or explicitly configured for live payments',
            config('promotions.allow_live') ? StripeCheckout::live() && StripeCheckout::enabled()
                : blank(config('promotions.stripe_secret')) && blank(config('promotions.webhook_secret')) && ! config('promotions.subscriptions'),
            'For a free launch, clear the Stripe secrets and disable live payments and subscriptions. Otherwise verify live mode and webhook signing.');

        $content = 'Public information';
        foreach (PublicInformation::POLICIES as $slug => $review) {
            $page = config('information.'.$slug);
            $check('policy.'.$slug, $content, $page['title'] ?? 'Missing policy',
                ! empty($page['sections']) && ! PublicInformation::isDraft($slug) && Route::has('info.'.$slug),
                $review.' Publish with an approved effective date.');
        }
        $check('indexing', $content, 'Public indexing and sitemap enabled', (bool) config('app.public_indexing'),
            'Keep indexing paused during a preview. Enable it and refresh the configuration cache at public launch.', false);
        $check('support', $content, 'Contact and support routes', Route::has('info.contact') && Route::has('guest.support.create')
            && Route::has('guest.support.store') && Route::has('safety'), 'Check the public contact form and reporting routes.');

        try {
            $migrator = app('migrator');
            $current = $migrator->repositoryExists()
                && ! array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $migrator->getRepository()->getRan());
            $check('database', $release, 'Database reachable and migrations applied', $current,
                'Confirm the database target, backup and pending migrations. Data checks require a current schema.');
            if ($current) {
                $this->dataChecks($check);
            }
        } catch (Throwable) {
            $check('database_error', $release, 'Database and launch data checks completed', false,
                'Check database connectivity, permissions and schema. Some checks could not run.');
        }

        $counts = array_count_values(array_column($checks, 'status')) + ['passed' => 0, 'blocked' => 0, 'review' => 0];

        return ['ready' => $counts['blocked'] === 0, 'counts' => $counts, 'checks' => $checks];
    }

    private function mail(): bool
    {
        $sender = config('mail.from.address');
        if (! filter_var($sender, FILTER_VALIDATE_EMAIL) || preg_match('/(@example\.(org|net|com)|\.(example|test|invalid|local))$/i', $sender)) {
            return false;
        }

        $mailer = config('mail.mailers.'.config('mail.default'));
        $transport = $mailer['transport'] ?? null;
        if ($transport !== 'smtp') {
            return ! in_array($transport, [null, 'log', 'array'], true);
        }

        $url = $mailer['url'] ?? null;
        $host = $url ? parse_url($url, PHP_URL_HOST) : ($mailer['host'] ?? null);
        $port = $url ? parse_url($url, PHP_URL_PORT) : ($mailer['port'] ?? null);
        $local = in_array(strtolower((string) $host), ['127.0.0.1', 'localhost', '[::1]', 'mailpit', 'mailhog'], true);

        return filled($host) && ! ($local && in_array((int) $port, [1025, 2525], true));
    }

    private function domains(): bool
    {
        $url = rtrim((string) config('app.url'), '/');
        $host = parse_url($url, PHP_URL_HOST);
        $domain = config('app.portal_domain');

        return $host && $url === 'https://'.$host && str_contains($host, '.')
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && ! filter_var($host, FILTER_VALIDATE_IP)
            && ! preg_match('/\.(test|invalid|local|localhost|example)$/i', $host)
            && (! $domain || ($domain === $host && config('fortify.domain') === 'app.'.$host
                && config('horizon.domain') === 'admin.'.$host && ltrim((string) config('session.domain'), '.') === $host))
            && Route::has(['home', 'login', 'admin.dashboard'])
            && Route::getRoutes()->getByName('home')?->getDomain() === ($domain ?: null)
            && Route::getRoutes()->getByName('login')?->getDomain() === ($domain ? 'app.'.$host : null)
            && Route::getRoutes()->getByName('admin.dashboard')?->getDomain() === ($domain ? 'admin.'.$host : null);
    }

    private function assets(): bool
    {
        $build = public_path('build/');
        if (is_file(public_path('hot')) || ! is_readable($build.'manifest.json')) {
            return false;
        }
        $manifest = json_decode(file_get_contents($build.'manifest.json'), true);
        foreach (['css/app.css', 'css/job-board.css', 'js/app.js', 'js/job-board.js'] as $entry) {
            if (empty($manifest['resources/'.$entry]['isEntry'])) {
                return false;
            }
        }
        foreach ($manifest as $item) {
            if (! is_array($item) || ! is_array($item['css'] ?? []) || ! is_array($item['assets'] ?? [])) {
                return false;
            }
            foreach ([$item['file'] ?? '', ...($item['css'] ?? []), ...($item['assets'] ?? [])] as $path) {
                if (! is_string($path) || str_contains($path, '..') || ! is_file($build.$path) || ! filesize($build.$path)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function storage(): bool
    {
        $private = realpath(config('filesystems.disks.local.root'));
        $shared = realpath(config('filesystems.disks.public.root'));

        return $shared && $private && $shared === realpath(public_path('storage'))
            && is_dir($private) && is_dir($shared) && is_writable($private) && is_writable($shared)
            && ! config('filesystems.disks.local.serve')
            && ! str_starts_with($private.'/', $shared.'/') && ! str_starts_with($private.'/', realpath(public_path()).'/');
    }

    private function dataChecks(callable $check): void
    {
        $group = 'Job board';
        $check('settings', $group, 'Platform settings initialized', PlatformSetting::whereKey(1)->exists(),
            'Verify the platform settings migration and restore the active settings record.');
        $check('taxonomy', $group, 'US states, ZIP coordinates and active job categories',
            State::whereHas('zipCodes', fn ($query) => $query->whereNotNull('latitude')->whereNotNull('longitude'))->count() >= 51
            && JobCategory::where('is_active', true)->exists(),
            'Verify the reference seeders and ZIP coordinate import.');
        $check('demo', $group, 'No demo accounts or sample listings', ! JobSource::whereSlug(DemoJobs::SOURCE)->exists()
            && ! User::where('email', 'like', '%@carbizjobs.invalid')->exists()
            && ! JobListing::where('apply_url', 'like', '%://carbizjobs.invalid%')->exists()
            && ! ExternalJob::where('apply_url', 'like', '%://carbizjobs.invalid%')->exists(),
            'Use a clean production database. Keep local demo accounts and listings in development.');
        $check('admin', $group, 'Verified administrator account', User::where('status', UserStatus::Active)->whereNotNull('email_verified_at')
            ->whereHas('roles', fn ($q) => $q->where('name', 'admin')->whereHas('permissions', fn ($p) => $p->where('name', 'admin.access')))
            ->where('email', 'not like', '%@carbizjobs.invalid')->exists(),
            'Assign the admin role privately to an active, verified account with administrator access.');
        $check('feeds', $group, 'Enabled providers configured and stored feeds fresh',
            JobSource::where('is_enabled', true)->where('slug', '!=', DemoJobs::SOURCE)->get()
                ->every(fn (JobSource $source) => isset(config('job-feeds')[$source->slug]) && $source->ready()
                    && ($source->driver() === 'live' || $source->last_synced_at?->gt(now()->subHours(JobSource::MAX_AGE_HOURS)))),
            'Review the provider configuration and import budget. Refresh or pause stale sources.');
        $check('help', $group, 'Published Help Center articles', HelpArticle::published()->exists(),
            'Publish the starter guides or approved replacement articles.', false);

        // Bound dashboard work even on large boards. Never render a page or record a listing view.
        $jobs = JobListing::discoverable()->with(['employer', 'employmentType'])->latest('published_at')->orderByDesc('id')->limit(25)->get();
        $check('listings', $group, 'Direct openings available for search', $jobs->isNotEmpty(),
            'Publish a genuine direct opening to check its canonical URL and structured data.', false);
        if ($jobs->isNotEmpty()) {
            $check('schema', $group, 'JobPosting data for '.$jobs->count().' recent direct '.str('opening')->plural($jobs->count()),
                $jobs->every(fn (JobListing $listing) => JobPosting::forListing($listing) !== null),
                'Review titles, descriptions, dates, application methods and locations on the newest listings.', false);
        }
    }
}
