<?php

namespace App\Http\Controllers;

use App\Enums\SupportRecord;
use App\Enums\UserStatus;
use App\Models\Employer;
use App\Models\FeatureIdea;
use App\Models\SupportMessage;
use App\Models\SupportReply;
use App\Models\SupportTicket;
use App\Services\TicketDesk;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SupportController
{
    public function index(Request $request): View
    {
        $staff = $request->routeIs('admin.support.*');
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => ['nullable', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'status' => ['nullable', Rule::in(array_keys(SupportTicket::STATUSES))],
            'queue' => ['nullable', Rule::in($staff ? ['mine', 'unassigned', 'overdue', 'active', 'safety', 'feedback'] : ['active'])],
        ] + ($staff ? [
            'kind' => ['nullable', Rule::in(array_keys(SupportTicket::FEEDBACK))],
            'feature' => 'nullable|integer|min:1',
            'priority' => ['nullable', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'agent' => 'nullable|integer|min:0',
            'sort' => ['nullable', Rule::in(['deadline', 'priority', 'oldest', 'latest'])],
        ] : []));
        $agents = $staff ? SupportTicket::agents()->get(['id', 'name']) : collect();
        $query = SupportTicket::whereNotNull('verified_at')
            ->when(! $staff, fn ($q) => $q->where('user_id', $request->user()->id));
        $queue = $filters['queue'] ?? null;
        $active = (clone $query)->whereIn('status', SupportTicket::STAFF_STATUSES);
        $counts = match (true) {
            ! $staff => [],
            $queue === 'feedback' => (clone $query)->whereNotNull('feedback_type')
                ->groupBy('feedback_type')->selectRaw('feedback_type, count(*) as total')->pluck('total', 'feedback_type'),
            default => SupportTicket::queueCounts($request->user()),
        };

        if ($queue === 'safety') {
            $query->whereIn('category', array_keys(SupportTicket::SAFETY));
        } elseif ($queue === 'feedback') {
            $query->whereNotNull('feedback_type')
                ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('feedback_type', $kind))
                ->when($filters['feature'] ?? null, fn ($q, $id) => $q->where('feature_idea_id', $id));
        } elseif ($queue) {
            $query = $active;
            match ($queue) {
                'mine' => $query->where('assigned_to', $request->user()->id),
                'unassigned' => $query->whereNull('assigned_to'),
                'overdue' => $query->where('response_due_at', '<', now()),
                default => null,
            };
        }
        if (filled($filters['q'] ?? null)) {
            $term = trim($filters['q']);
            $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($q) use ($term, $like, $staff) {
                $q->whereRaw("subject LIKE ? ESCAPE '!'", [$like]);
                if ($staff) {
                    $q->orWhereHas('requester', fn ($user) => $user->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhere('email', $term));
                }
                if (preg_match('/^(?:SUP-|#)?([0-9]{1,18})$/i', $term, $match)) {
                    $q->orWhere('id', (int) $match[1]);
                }
            });
        }
        if ($staff) {
            if (isset($filters['agent'])) {
                $query->where('assigned_to', $filters['agent'] ?: null);
            }
            if (isset($filters['priority'])) {
                $query->where('priority', $filters['priority']);
            }
            match ($filters['sort'] ?? 'deadline') {
                'priority' => $query->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END"),
                'oldest' => $query->oldest('verified_at'),
                'latest' => $query->latest('last_activity_at'),
                default => $query->orderByRaw('CASE WHEN response_due_at IS NULL THEN 1 ELSE 0 END')->orderBy('response_due_at'),
            };
        }
        $tickets = $query->when($staff, fn ($q) => $q->with(['assignee:id,name', 'requester:id,name']))
            ->when($filters['status'] ?? null, fn ($q, $value) => $q->where('status', $value))
            ->when($filters['category'] ?? null, fn ($q, $value) => $q->where('category', $value))
            ->latest('last_activity_at')->latest('id')->paginate(15)->withQueryString();

        return view('support.index', compact('tickets', 'filters', 'counts', 'staff', 'queue', 'agents'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $guest = $request->routeIs('guest.support.*');
        if ($guest && $request->user()?->hasVerifiedEmail()) {
            return to_route('support.create', $request->only('category', 'reported_company'));
        }

        $companies = ! $guest && $request->user()->can('employer-portal')
            ? Employer::disputableBy($request->user())->pluck('name', 'id') : collect();
        $reported = $request->query('reported_company');
        $target = is_string($reported) && $reported !== ''
            ? Employer::openToReports()->where('profile_slug', $reported)->firstOrFail(['name', 'profile_slug']) : null;
        $paused = ! $guest && $request->user()->messagingPauseUntil();

        return view('support.create', compact('guest', 'companies', 'target', 'paused'));
    }

    public function store(Request $request, TicketDesk $desk): RedirectResponse
    {
        $guest = $request->routeIs('guest.support.*');
        $data = $request->validate($this->messageRules() + [
            'subject' => 'required|string|max:150',
            'company_id' => 'exclude_unless:category,dispute|required|integer|min:1',
            'reported_company' => 'exclude_unless:category,impersonation|required|string|max:255',
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', Rule::in(['low', 'normal', 'high'])],
        ] + ($guest ? [
            'name' => 'required|string|max:100',
            'email' => 'required|string|email:rfc|max:254',
        ] : []));

        if ($data['category'] === 'dispute') {
            abort_unless(! $guest && $request->user()->can('employer-portal'), 403);
            Employer::disputableBy($request->user())->findOrFail($data['company_id']);
        } elseif ($data['category'] === 'impersonation') {
            $data['company_id'] = Employer::openToReports()->where('profile_slug', $data['reported_company'])->firstOrFail()->id;
        } elseif ($data['category'] === 'messaging_appeal') {
            abort_unless(! $guest && $request->user()->messagingPauseUntil(), 403);
        }
        if (isset(SupportTicket::SAFETY[$data['category']])) {
            $data['priority'] = 'high';
        }
        if ($guest) {
            $this->limitEmail($data['email']);
        }
        $ticket = $desk->create($guest ? null : $request->user(), $data);

        return $guest
            ? to_route('guest.support.show', $ticket)->with('notice', 'Check your email to confirm your request.')
            : to_route('support.show', $ticket)->with('notice', $ticket->number().' submitted.');
    }

    public function feedback(Request $request, TicketDesk $desk): JsonResponse
    {
        $user = $request->user();
        abort_if($user && (! $user->hasVerifiedEmail() || $user->status !== UserStatus::Active), 403);
        $data = $request->validate([
            'feedback_type' => ['required', Rule::in(array_keys(SupportTicket::FEEDBACK))],
            'subject' => 'required|string|max:150',
            'body' => 'required|string|max:8000',
            'screenshots' => 'sometimes|array|max:5',
            'screenshots.*' => 'required|image|mimes:png,jpg,jpeg,webp|extensions:png,jpg,jpeg,webp|max:5120',
        ] + ($user ? [] : [
            'name' => 'required|string|max:100',
            'email' => 'required|string|email:rfc|max:254',
        ]));
        if (! $user) {
            $this->limitEmail($data['email']);
        }
        $bug = $data['feedback_type'] === 'bug';
        $ticket = $desk->create($user, $data + [
            'category' => $bug ? 'technical' : 'other',
            'priority' => $bug ? 'normal' : 'low',
            'attachments' => $data['screenshots'] ?? [],
        ]);

        return response()->json(['message' => $user
            ? 'Thank you. Track '.$ticket->number().' in My support requests.'
            : 'Check your email to confirm your feedback.'], 201);
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        $guest = $request->routeIs('guest.support.*');
        $staff = $request->routeIs('admin.support.*');
        if ($guest && $ticket->guest() && ! $this->hasGrant($request, $ticket)) {
            return view('support.access', ['ticket' => $ticket, 'valid' => false]);
        }
        $this->authorizeThread($request, $ticket);
        $messages = $ticket->conversation($staff)->when($staff, fn ($q) => $q->with('author:id,name'))
            ->latest('id')->paginate(25);
        $agents = $staff ? SupportTicket::agents()->get(['id', 'name']) : collect();

        $links = $staff ? SupportRecord::links($request->user(), $ticket) : [];
        $replies = $staff && $ticket->status !== 'closed'
            ? SupportReply::where('active', true)->orderByRaw('CASE WHEN category = ? THEN 0 WHEN category IS NULL THEN 1 ELSE 2 END', [$ticket->category])
                ->orderBy('title')->get() : collect();

        $ideas = $staff && $ticket->feedback_type === 'idea'
            ? FeatureIdea::orderBy('title')->get(['id', 'title', 'published']) : collect();

        return view('support.show', compact('ideas', 'guest', 'staff', 'ticket', 'messages', 'agents', 'links', 'replies'));
    }

    public function rate(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeThread($request, $ticket);
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'revision' => 'required|integer|min:1']);
        $saved = SupportTicket::whereKey($ticket->id)->whereNotNull('verified_at')
            ->whereIn('status', ['resolved', 'closed'])->whereNull('rating')
            ->where('revision', $data['revision'])->update(['rating' => $data['rating'], 'rated_at' => now()]);
        if (! $saved) {
            throw ValidationException::withMessages(['rating' => 'This request has changed or already has a rating. Reload to see the latest status.']);
        }

        return to_route($ticket->guest() ? 'guest.support.show' : 'support.show', $ticket)->with('notice', 'Thank you for rating your support experience.');
    }

    public function reply(Request $request, SupportTicket $ticket, TicketDesk $desk): RedirectResponse
    {
        $this->authorizeThread($request, $ticket);
        $staff = $request->routeIs('admin.support.*');
        $guest = $request->routeIs('guest.support.*');
        // A thumbnail or PDF may be the last GET in the session. Return validation errors to the thread.
        $route = $staff ? 'admin.support.show' : ($guest ? 'guest.support.show' : 'support.show');
        $request->session()->setPreviousUrl(route($route, $ticket));
        $data = $request->validate($this->messageRules() + [
            'mode' => $staff ? 'required|in:reply,note' : 'prohibited',
            'internal' => 'prohibited',
            'decision' => $staff && $request->input('mode') === 'reply' ? ['nullable', Rule::in(array_keys($ticket->decisions($request->user())))] : 'prohibited',
            'revision' => 'required_with:decision|integer|min:1',
        ]);
        $internal = $staff && $data['mode'] === 'note';
        $desk->reply($ticket, $guest ? null : $request->user(), $data, $staff, $internal);

        return redirect(route($route, $ticket).'#latest')->with('notice', $internal ? 'Internal note added.' : (filled($data['decision'] ?? null) ? 'Decision sent and recorded.' : 'Reply sent.'));
    }

    public function manage(Request $request, SupportTicket $ticket, TicketDesk $desk): RedirectResponse
    {
        $this->authorizeThread($request, $ticket);
        $request->session()->setPreviousUrl(route('admin.support.show', $ticket));
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'assigned_to' => 'present|nullable|integer|min:1',
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'status' => ['required', Rule::in(array_keys(SupportTicket::STATUSES))],
        ]);
        $desk->manage($ticket, $request->user(), $data);

        return to_route('admin.support.show', $ticket)->with('notice', 'Ticket details saved.');
    }

    public function file(Request $request, SupportTicket $ticket, int $message, int $file): StreamedResponse
    {
        $this->authorizeThread($request, $ticket);
        $entry = $ticket->conversation($request->routeIs('admin.support.*'))->findOrFail($message);
        $attachment = $entry->attachments[$file] ?? null;
        abort_unless($attachment && Storage::disk('local')->exists($attachment['path']), 404);
        $inline = $request->boolean('preview') && in_array($attachment['mime'], SupportMessage::PREVIEW_TYPES, true);

        return Storage::disk('local')->response($attachment['path'], $attachment['name'], [
            'Content-Type' => $inline ? $attachment['mime'] : 'application/octet-stream',
            // Browser PDF viewers need their built-in plugin. Only the ticket host may frame the response.
            'Content-Security-Policy' => $inline && $attachment['mime'] === 'application/pdf'
                ? "default-src 'none'; object-src 'self'; frame-ancestors 'self'"
                : "sandbox; default-src 'none'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }

    public function access(Request $request, SupportTicket $ticket): View
    {
        abort_unless($ticket->guest(), 404);
        $valid = $request->hasValidSignature() && $request->integer('version') === $ticket->access_version;

        return view('support.access', compact('ticket', 'valid'));
    }

    public function confirm(Request $request, SupportTicket $ticket, TicketDesk $desk): RedirectResponse
    {
        abort_unless($ticket->guest() && $request->hasValidSignature(), 403);
        // The signature covers the URL, never a version supplied in the request body.
        $version = (int) $request->query('version');
        if (! $desk->confirmGuest($ticket, $version)) {
            return to_route('guest.support.show', $ticket)->with('notice', 'This link has already been used.');
        }
        $request->session()->regenerate();
        $request->session()->put('support.access.'.$ticket->reference, now()->addMinutes(config('support.guest_session_minutes'))->timestamp);

        return to_route('guest.support.show', $ticket)->with('notice', 'Your support request is ready.');
    }

    public function resend(Request $request, SupportTicket $ticket, TicketDesk $desk): RedirectResponse
    {
        abort_unless($ticket->guest(), 404);
        $data = $request->validate(['email' => 'required|string|email:rfc|max:254']);
        $this->limitEmail($data['email']);
        if (strcasecmp($ticket->guest_email, $data['email']) === 0) {
            $desk->sendLink($ticket);
        }

        return to_route('guest.support.show', $ticket)->with('notice', 'If the address matches, a link will arrive shortly.');
    }

    private function hasGrant(Request $request, SupportTicket $ticket): bool
    {
        return $ticket->verified_at && $request->session()->get('support.access.'.$ticket->reference, 0) > now()->timestamp;
    }

    private function authorizeThread(Request $request, SupportTicket $ticket): void
    {
        abort_unless($ticket->verified_at, 404);
        // Staff access always goes through the admin host, permission and 2FA middleware.
        abort_unless(match (true) {
            $request->routeIs('admin.support.*') => $request->user()->can(['admin.access', 'support.manage']),
            $request->routeIs('guest.support.*') => $ticket->guest() && $this->hasGrant($request, $ticket),
            default => $ticket->user_id === $request->user()->id,
        }, 404);
    }

    private function limitEmail(string $email): void
    {
        $key = 'support-mail:'.hash('sha256', Str::lower($email));
        abort_if(RateLimiter::tooManyAttempts($key, 4), 429);
        RateLimiter::hit($key, 3600);
    }

    private function messageRules(): array
    {
        return [
            'body' => 'required|string|max:8000',
            'attachments' => 'sometimes|array|max:5',
            'attachments.*' => ['required', 'file', 'max:20480', 'mimes:pdf,png,jpg,jpeg,webp,txt,csv,doc,docx,xls,xlsx', 'extensions:pdf,png,jpg,jpeg,webp,txt,csv,doc,docx,xls,xlsx'],
        ];
    }
}
