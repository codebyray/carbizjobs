<?php

namespace App\Http\Controllers\Admin;

use App\Models\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class SupportReportController
{
    public function __invoke(Request $request): View
    {
        $days = (int) ($request->validate(['days' => 'sometimes|integer|in:7,30,90'])['days'] ?? 30);
        $end = now('UTC');
        $start = $end->copy()->startOfDay()->subDays($days - 1);
        $categories = array_fill_keys(array_keys(SupportTicket::CATEGORIES), 0);
        $received = $resolved = $answered = $guests = $responseSeconds = 0;

        // Measure the same cohort throughout. Guests enter the queue at verification.
        $tickets = SupportTicket::whereBetween('verified_at', [$start, $end])
            ->select('id', 'verified_at', 'category', 'status', 'first_response_at')
            ->selectRaw('guest_email IS NOT NULL AS is_guest')->lazyById();
        foreach ($tickets as $ticket) {
            $received++;
            $categories[$ticket->category]++;
            $guests += (int) $ticket->is_guest;
            if (in_array($ticket->status, ['resolved', 'closed'], true)) {
                $resolved++;
            }
            if ($ticket->first_response_at) {
                $answered++;
                $responseSeconds += $ticket->first_response_at->timestamp - $ticket->verified_at->timestamp;
            }
        }
        arsort($categories);
        $minutes = $answered ? round($responseSeconds / $answered / 60) : null;
        $average = match (true) {
            $minutes === null => '—',
            $minutes < 1 => '< 1 min',
            $minutes < 60 => $minutes.' min',
            default => intdiv((int) $minutes, 60).'h '.($minutes % 60).'m',
        };

        $workload = SupportTicket::whereNotNull('verified_at')->whereIn('status', ['open', 'in_progress', 'waiting'])
            ->select('assigned_to')->with('assignee:id,name')
            ->selectRaw("SUM(CASE WHEN status = 'waiting' THEN 0 ELSE 1 END) AS pending")
            ->selectRaw("SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END) AS waiting")
            ->selectRaw('SUM(CASE WHEN response_due_at < ? THEN 1 ELSE 0 END) AS overdue', [$end])
            ->groupBy('assigned_to')->orderByDesc('overdue')->orderByDesc('pending')->get();

        return view('support.report', compact('start', 'end', 'days', 'received', 'resolved', 'answered', 'average', 'guests', 'categories', 'workload'));
    }
}
