<?php

namespace App\Http\Controllers;

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\ProviderMonth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class LiveJobOutboundController
{
    public function __invoke(Request $request, string $slug): RedirectResponse
    {
        $source = JobSource::liveProviders()->firstWhere('slug', $slug);
        abort_unless($source, 404);
        try {
            $ticket = json_decode(Crypt::decryptString($request->input('ticket')), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(404);
        }
        abort_unless(($ticket['slug'] ?? null) === $slug && ($ticket['until'] ?? 0) > now()->timestamp
            && in_array(strtolower(parse_url($ticket['url'], PHP_URL_HOST)), config('job-feeds')[$slug]['hosts'], true)
            && ! JobListing::visible()->where('deduplication_key', $ticket['key'])->exists()
            && ! ExternalJob::visible()->where('deduplication_key', $ticket['key'])->exists(), 404);
        ProviderMonth::forProvider($slug)->increment('clicks');

        return redirect()->away($ticket['url'], 303, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
