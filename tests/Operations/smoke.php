<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli' || ! str_starts_with(basename(getcwd()), 'cbj-release-') || ! is_file('database/release.sqlite')) {
    exit(1);
}

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$url = 'https://'.$argv[1];
$request = Request::create($url);
$response = $kernel->handle($request);
$body = $response->getContent();
$valid = match ($argv[1]) {
    'admin.board.example/launch', 'app.board.example/shortcuts/applications' => $response->isRedirect('https://app.board.example/login'),
    'app.board.example/login' => $response->isOk() && $response->headers->get('X-Robots-Tag') === 'noindex, nofollow',
    'app.board.example/manifest.webmanifest' => $response->isOk() && json_decode($body, true)['start_url'] === '/dashboard'
        && json_decode($body, true)['shortcuts'][0]['url'] === '/shortcuts/applications'
        && is_file(public_path('images/portal-512.png')),
    'app.board.example/portal-worker.js' => $response->isOk() && str_starts_with($response->headers->get('Content-Type'), 'text/javascript')
        && str_contains($body, 'You’re offline'),
    'board.example/up' => $response->isOk(),
    'board.example/sitemap.xml' => $response->isOk() && str_contains($body, '<loc>https://board.example/jobs</loc>')
        && ! str_contains($body, 'admin.board.example') && ! str_contains($body, 'app.board.example'),
    'board.example/robots.txt' => $response->isOk() && str_contains($body, 'Sitemap: https://board.example/sitemap.xml'),
    default => $response->isOk() && str_contains($body, 'rel="canonical" href="'.rtrim($url, '/').'"')
        && ! str_contains($body, '"JobPosting"'),
};
$kernel->terminate($request, $response);
if (! $valid) {
    fwrite(STDERR, 'Unexpected response for '.$argv[1].' ('.$response->getStatusCode().")\n");
    exit(1);
}
