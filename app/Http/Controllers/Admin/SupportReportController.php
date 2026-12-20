<?php

namespace App\Http\Controllers\Admin;

use App\Models\HelpArticle;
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
        $resolutionSeconds = $timed = $ratings = $ratingTotal = $open = 0;
        $received = $resolved = $answered = $guests = $responseSeconds = 0;

        // Measure the same cohort throughout. Guests enter the queue at verification.
        $tickets = SupportTicket::whereBetween('verified_at', [$start, $end])
            ->select('id', 'verified_at', 'category', 'status', 'first_response_at', 'resolved_at', 'rating')
            ->selectRaw('guest_email IS NOT NULL AS is_guest')->lazyById();
        foreach ($tickets as $ticket) {
            $received++;
            $categories[$ticket->category]++;
            $guests += (int) $ticket->is_guest;
            if (in_array($ticket->status, ['resolved', 'closed'], true)) {
                $resolved++;
                if ($ticket->resolved_at) {
                    $timed++;
                    $resolutionSeconds += $ticket->resolved_at->timestamp - $ticket->verified_at->timestamp;
                }
            }
            if ($ticket->status === 'open') {
                $open++;
            }
            if ($ticket->rating) {
                $ratings++;
                $ratingTotal += $ticket->rating;
            }
            if ($ticket->first_response_at) {
                $answered++;
                $responseSeconds += $ticket->first_response_at->timestamp - $ticket->verified_at->timestamp;
            }
        }
        arsort($categories);
        $average = $this->duration($responseSeconds, $answered);
        $resolution = $this->duration($resolutionSeconds, $timed);
        $satisfaction = $ratings ? number_format($ratingTotal / $ratings, 1).' / 5' : '—';

        $articles = HelpArticle::published()->select(['id', 'title', 'slug'])->withCount([
            'votes as total' => fn ($query) => $query->whereBetween('created_at', [$start, $end]),
            'votes as helpful' => fn ($query) => $query->whereBetween('created_at', [$start, $end])->where('helpful', true),
        ])->orderByDesc('total')->orderBy('title')->paginate(15)->withQueryString();

        $workload = SupportTicket::whereNotNull('verified_at')->whereIn('status', ['open', 'in_progress', 'waiting'])
            ->select('assigned_to')->with('assignee:id,name')
            ->selectRaw("SUM(CASE WHEN status = 'waiting' THEN 0 ELSE 1 END) AS pending")
            ->selectRaw("SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END) AS waiting")
            ->selectRaw('SUM(CASE WHEN response_due_at < ? THEN 1 ELSE 0 END) AS overdue', [$end])
            ->groupBy('assigned_to')->orderByDesc('overdue')->orderByDesc('pending')->get();

        return view('support.report', compact('start', 'end', 'days', 'received', 'resolved', 'answered', 'average', 'guests', 'categories', 'workload', 'open', 'resolution', 'satisfaction', 'ratings', 'articles'));
    }

    private function duration(int $seconds, int $count): string
    {
        if (! $count) {
            return '—';
        }
        $minutes = (int) round($seconds / $count / 60);

        return match (true) {
            $minutes < 1 => '< 1 min',
            $minutes < 60 => $minutes.' min',
            default => intdiv($minutes, 60).'h '.($minutes % 60).'m',
        };
    }
}
