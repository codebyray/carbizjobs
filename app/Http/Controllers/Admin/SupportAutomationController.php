<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditEvent;
use App\Models\SupportAutomationSetting;
use App\Services\SupportAutomation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SupportAutomationController
{
    public function index(SupportAutomation $automation): View
    {
        $settings = SupportAutomationSetting::current();

        return view('support.automation', [
            'settings' => $settings,
            'counts' => $automation->run($settings, preview: true),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'reminders' => 'required|boolean',
            'auto_close' => 'required|boolean',
            'overdue_alerts' => 'required|boolean',
            'reminder_days' => 'required|integer|between:1,90',
            'close_days' => 'required|integer|between:2,365'.($request->boolean('reminders') && $request->boolean('auto_close') ? '|gt:reminder_days' : ''),
        ], ['close_days.gt' => 'Allow at least a day between the reminder and closure.']);
        DB::transaction(function () use ($data, $request) {
            $settings = SupportAutomationSetting::lockForUpdate()->findOrFail(1);
            if ($settings->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'These rules changed. Reload before saving.']);
            }
            $before = $settings->only(SupportAutomationSetting::FIELDS);
            foreach (SupportAutomationSetting::FIELDS as $field) {
                $settings->$field = $data[$field];
            }
            if ($settings->isDirty()) {
                $settings->revision++;
                $settings->saveOrFail();
                $event = AdminAuditEvent::begin($request->user(), $settings, 'support-rules');
                $event->compare($before, $settings->only(SupportAutomationSetting::FIELDS));
                $event->finish('completed');
            }
        });

        return to_route('admin.support.automation')->with('notice', 'Support automation settings saved.');
    }
}
