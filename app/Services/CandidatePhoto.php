<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final class CandidatePhoto
{
    public function store(UploadedFile $file): string
    {
        return ProfileImage::store($file, 'candidate-photos/'.Str::uuid().'.jpg', true, 'photo');
    }
}
