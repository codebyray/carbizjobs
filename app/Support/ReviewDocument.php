<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReviewDocument
{
    public static function inspect(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mime = $file->getMimeType();
        $valid = match ($mime) {
            'application/pdf' => $extension === 'pdf' && str_starts_with($file->get(), '%PDF-') && str_contains(substr($file->get(), -4096), '%%EOF'),
            'image/png', 'image/jpeg' => in_array($extension, $mime === 'image/png' ? ['png'] : ['jpg', 'jpeg'], true)
                && ($image = @getimagesize($file->path())) && $image['mime'] === $mime && $image[0] * $image[1] <= 25000000,
            default => false,
        };
        if (! $valid) {
            throw ValidationException::withMessages(['file' => 'Choose a valid PDF, PNG or JPEG. Images must be 25 megapixels or smaller.']);
        }

        $name = Str::of(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))
            ->replaceMatches('/[\p{C}\/\\\\]+/u', ' ')->squish()->limit(100, '')->toString();

        return ['filename' => ($name ?: 'Certification').'.'.$extension, 'size' => $file->getSize(), 'mime' => $mime];
    }
}
