<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AlertSchedule
{
    public static function validate(Request $request, bool $following = false): array
    {
        $data = $request->validate([
            'frequency' => ['required', $following ? 'in:instant,daily,weekly,paused' : 'in:instant,daily,weekly'],
            'delivery_time' => ['exclude_if:frequency,instant,paused', 'nullable', 'date_format:H:i'],
            'timezone' => ['exclude_if:frequency,instant,paused', 'required_with:delivery_time', 'nullable', Rule::in(array_keys(UsTimeZones::options()))],
        ]);

        return [
            'frequency' => $data['frequency'],
            'delivery_time' => $data['delivery_time'] ?? null,
            'timezone' => empty($data['delivery_time']) ? null : $data['timezone'],
        ];
    }
}
