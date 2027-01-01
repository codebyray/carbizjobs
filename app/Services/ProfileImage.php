<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ProfileImage
{
    public static function store(UploadedFile $file, string $path, bool $square, string $field): string
    {
        // Decode and re-encode. Do not retain originals or camera metadata.
        $source = @imagecreatefromstring($file->get());
        if (! $source) {
            throw ValidationException::withMessages([$field => 'Please select a valid photo.']);
        }
        if ($file->getMimeType() === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = @exif_read_data($file->path())['Orientation'] ?? 1;
            $rotation = match ($orientation) {
                3, 4 => 180, 5, 6 => -90, 7, 8 => 90, default => 0,
            };
            if ($rotation) {
                $source = imagerotate($source, $rotation, 0);
            }
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($source, IMG_FLIP_HORIZONTAL);
            }
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $cropWidth = $square ? min($width, $height) : $width;
        $cropHeight = $square ? $cropWidth : $height;
        $scale = min(1, ($square ? 640 : 1600) / max($cropWidth, $cropHeight));
        $w = max(1, (int) round($cropWidth * $scale));
        $h = max(1, (int) round($cropHeight * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, 0, 0, intdiv($width - $cropWidth, 2), intdiv($height - $cropHeight, 2),
            $w, $h, $cropWidth, $cropHeight);
        $stream = fopen('php://temp', 'w+b');
        try {
            throw_unless(imagejpeg($out, $stream, 88) && rewind($stream) && Storage::disk('local')->put($path, $stream),
                new \RuntimeException('Could not save the profile photo.'));

            return $path;
        } finally {
            fclose($stream);
        }
    }
}
