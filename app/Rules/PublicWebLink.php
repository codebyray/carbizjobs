<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PublicWebLink implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $url = is_string($value) && strlen($value) <= 4096 && filter_var($value, FILTER_VALIDATE_URL)
            ? parse_url($value) : false;
        $host = strtolower(rtrim($url['host'] ?? '', '.'));
        if (! in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)
            || isset($url['user']) || isset($url['pass']) || ! str_contains($host, '.')
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || preg_match('/\.(invalid|localhost|local|test|\d+)$/', $host)) {
            $fail('Enter a public web address starting with https:// or http://.');
        }
    }
}
