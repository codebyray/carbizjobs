<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SupportAutomationSetting extends Model
{
    public const FIELDS = ['reminders', 'reminder_days', 'auto_close', 'close_days', 'overdue_alerts'];

    protected function casts(): array
    {
        return [
            'reminders' => 'boolean', 'auto_close' => 'boolean', 'overdue_alerts' => 'boolean',
            'reminder_days' => 'integer', 'close_days' => 'integer', 'revision' => 'integer',
        ];
    }

    public static function current(): self
    {
        return self::findOrFail(1);
    }
}
