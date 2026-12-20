<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CandidatePhoto
{
    public function store(UploadedFile $file): string
    {
        // Decode and re-encode a square thumbnail. Do not retain originals or camera metadata.
        $source = @imagecreatefromstring($file->get());
        if (! $source) {
            throw ValidationException::withMessages(['photo' => 'Please select a valid photo.']);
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
        $side = min(imagesx($source), imagesy($source));
        $size = min(640, $side);
        $out = imagecreatetruecolor($size, $size);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, 0, 0, intdiv(imagesx($source) - $side, 2), intdiv(imagesy($source) - $side, 2),
            $size, $size, $side, $side);
        $stream = fopen('php://temp', 'w+b');
        try {
            $path = 'candidate-photos/'.Str::uuid().'.jpg';
            throw_unless(imagejpeg($out, $stream, 88) && rewind($stream) && Storage::disk('local')->put($path, $stream),
                new \RuntimeException('Could not save the profile photo.'));

            return $path;
        } finally {
            fclose($stream);
        }
    }
}
