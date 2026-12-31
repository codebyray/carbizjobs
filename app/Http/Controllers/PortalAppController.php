<?php

namespace App\Http\Controllers;

use App\Support\PortalNavigation;
use Illuminate\Foundation\Vite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PortalAppController
{
    public function manifest(): Response
    {
        return $this->asset([
            'id' => '/dashboard',
            'name' => 'Car Business Jobs',
            'short_name' => 'CarBizJobs',
            'description' => 'Manage your automotive job search or hiring from your dashboard.',
            'lang' => 'en-US',
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f3f7fc',
            'theme_color' => '#071529',
            'shortcuts' => collect(PortalNavigation::LAUNCH)->map(fn ($name, $key) => [
                'name' => $name, 'url' => route('portal.shortcut', $key, absolute: false),
            ])->values()->all(),
            'icons' => [
                ['src' => '/images/portal-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/images/portal-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => '/images/portal-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 'application/manifest+json');
    }

    public function shortcut(Request $request, string $shortcut): RedirectResponse
    {
        $links = PortalNavigation::destinations($request->user());
        if ($shortcut === 'applications') {
            $shortcut = isset($links['applicants']) ? 'applicants' : 'applied';
        }

        return to_route($links[$shortcut][0] ?? $request->user()->dashboardRoute());
    }

    public function worker(Vite $vite): Response
    {
        // A new frontend build should trigger the browser's worker update lifecycle too.
        $build = $vite->manifestHash() ?? 'development';
        $script = file_get_contents(resource_path('js/portal-worker.js'));

        return $this->asset("// Portal build $build\n".$script, 'text/javascript');
    }

    private function asset(array|string $content, string $type): Response
    {
        // Never claim the public board or admin routes in single-host deployments.
        abort_unless(config('fortify.domain') === request()->getHost(), 404);

        return response(is_array($content) ? json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : $content, 200, [
            'Content-Type' => $type.'; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
