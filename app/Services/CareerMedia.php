<?php

namespace App\Services;

use App\Models\Employer;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CareerMedia
{
    public static function allowed(Employer $company): bool
    {
        return (new CompanyEntitlements($company))->allows('career_media');
    }

    // Only a provider and video ID survive. Never render supplied HTML or load a user-supplied host.
    public static function canonical(?string $url): ?string
    {
        if (preg_match('~^https://(?:(?:www\.|m\.)?youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([a-zA-Z0-9_-]{11})(?:[?&#].*)?$~D', $url ?? '', $id)) {
            return 'https://www.youtube.com/watch?v='.$id[1];
        }
        if (preg_match('~^https://(?:www\.)?vimeo\.com/([0-9]{1,12})/?(?:[?#].*)?$~D', $url ?? '', $id)) {
            return 'https://vimeo.com/'.$id[1];
        }

        return null;
    }

    public static function embed(?string $url): ?string
    {
        $canonical = self::canonical($url);
        if (! $canonical) {
            return null;
        }

        return str_starts_with($canonical, 'https://vimeo.com/')
            ? 'https://player.vimeo.com/video/'.basename($canonical).'?dnt=1'
            : 'https://www.youtube-nocookie.com/embed/'.substr($canonical, -11);
    }

    public static function path(Employer $company, string $id): string
    {
        return 'career-photos/'.$company->id.'/'.$id.'.jpg';
    }

    public static function photo(Employer $company, string $id): StreamedResponse
    {
        abort_unless(in_array($id, array_column($company->career_photos ?? [], 'id'), true), 404);
        $path = self::path($company, $id);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, 'workplace.jpg', [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
