<?php

namespace App\Http\Controllers;

use App\Models\CalendarConnection;
use App\Models\InterviewAvailability;
use App\Models\User;
use App\Services\InterviewTimes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterviewAvailabilityController
{
    public function edit(Request $request): View
    {
        $settings = InterviewAvailability::find($request->user()->id) ?? new InterviewAvailability;

        $connections = CalendarConnection::where('user_id', $request->user()->id)
            ->get(['provider', 'checked_at', 'failed_at'])->keyBy('provider');

        return view('interviews.availability', compact('settings', 'connections'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:0',
            'enabled' => 'required|boolean',
            'timezone' => ['required', Rule::in(array_keys(InterviewTimes::zones()))],
            'buffer' => ['required', 'integer', Rule::in(InterviewAvailability::BUFFERS)],
            'notice' => ['required', 'integer', Rule::in(InterviewAvailability::NOTICES)],
            'hours' => 'sometimes|array:1,2,3,4,5,6,7',
            'hours.*' => 'array:0,1',
            'hours.*.*' => 'array:start,end',
            'hours.*.*.start' => 'nullable|date_format:H:i',
            'hours.*.*.end' => 'nullable|date_format:H:i',
            'exceptions' => 'sometimes|array|max:30',
            'exceptions.*' => 'nullable|date_format:Y-m-d|distinct',
        ]);

        $hours = [];
        foreach ($data['hours'] ?? [] as $day => $windows) {
            $previous = null;
            ksort($windows);
            foreach ($windows as $window) {
                $start = $window['start'] ?? null;
                $end = $window['end'] ?? null;
                if (! $start && ! $end) {
                    continue;
                }
                if (! $start || ! $end || $start >= $end || ($previous && $start < $previous)) {
                    throw ValidationException::withMessages(['hours' => 'Check '.InterviewAvailability::DAYS[$day].'. Enter both times in order without overlapping.']);
                }
                $hours[$day][] = compact('start', 'end');
                $previous = $end;
            }
        }
        if ($data['enabled'] && ! $hours) {
            throw ValidationException::withMessages(['hours' => 'Add at least one time range or turn off weekly availability.']);
        }

        DB::transaction(function () use ($request, $data, $hours) {
            // Serialize edits with bookings, including the first save of a calendar.
            $id = User::lockForUpdate()->findOrFail($request->user()->id)->id;
            $settings = InterviewAvailability::lockForUpdate()->find($id) ?? new InterviewAvailability;
            if ($settings->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Your availability changed. Reload the page before saving.']);
            }
            $settings->user_id = $id;
            $settings->enabled = $data['enabled'];
            $settings->timezone = $data['timezone'];
            $settings->buffer = $data['buffer'];
            $settings->notice = $data['notice'];
            $settings->hours = $hours;
            $settings->exceptions = array_values(array_filter($data['exceptions'] ?? []));
            $settings->revision++;
            $settings->saveOrFail();
        }, 3);

        return to_route('interviews.availability')->with('notice', 'Interview availability saved.');
    }
}
