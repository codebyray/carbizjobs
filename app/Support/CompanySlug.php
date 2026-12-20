<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CompanySlug
{
    // Reserve account routes and never reuse the URL of a soft-deleted employer.
    public static function available(string $name): string
    {
        $base = rtrim(Str::limit(Str::slug($name), 160, ''), '-') ?: 'employer';
        $slug = $base;
        $suffix = 1;
        while ($slug === 'create' || DB::table('employers')->where('profile_slug', $slug)->exists()) {
            $slug = $base.'-'.++$suffix;
        }

        return $slug;
    }
}
