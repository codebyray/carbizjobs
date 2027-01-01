<?php

namespace App\Services;

use App\Models\Employer;
use App\Support\DemoEnvironment;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

final class SharingKit
{
    public static function assets(Employer $company, array $channels, callable $link, bool $sample = false): array
    {
        $urls = collect($channels)->map(fn ($label, $key) => $link($key))->all();
        $writer = new Writer(new GDLibRenderer(800));
        $codes = [];
        foreach (['qr', 'flyer', 'graphic'] as $channel) {
            $codes[$channel] = 'data:image/png;base64,'.base64_encode(
                $writer->writeString($urls[$channel], ecLevel: ErrorCorrectionLevel::M())
            );
        }

        return [
            'company' => $company->name, 'logo' => parse_url($company->logoUrl() ?? '', PHP_URL_PATH) ?: null,
            'background' => '/images/automotive.webp', 'brand' => '/images/logo_white.png',
            'codes' => $codes, 'urls' => $urls, 'channels' => array_diff_key($channels, $codes),
            'test' => $sample || DemoEnvironment::enabled(),
        ];
    }
}
