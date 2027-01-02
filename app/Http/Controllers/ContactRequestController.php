<?php

namespace App\Http\Controllers;

use App\Actions\ContactCandidate;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Services\VerificationEngagement;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ContactRequestController
{
    public function store(Request $request, string $handle, ContactCandidate $action): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'employer_id' => 'required|integer|min:1',
            'recruiter_profile_id' => 'nullable|integer|min:1',
            'job_listing_id' => 'nullable|integer|min:1',
            'introduction' => ContactCandidate::MESSAGE_RULES,
            'origin' => 'nullable|string|max:2048',
        ], ['introduction.not_regex' => 'Leave out links, phone numbers and email addresses. Attach an active listing instead.']);
        $contact = $action->send($request->user(), $handle, $data);
        VerificationEngagement::interaction($request->user(), 'contact', [$contact->candidate_profile_id]);
        $url = route('employer.contacts.index', ['request' => $contact->id]);
        $message = 'Contact request sent.';

        return $request->expectsJson() ? response()->json(compact('message', 'url'), 201) : redirect()->to($url)->with('notice', $message);
    }

    public function received(Request $request): View
    {
        return $this->inbox($request, true);
    }

    public function sent(Request $request): View
    {
        return $this->inbox($request, false);
    }

    private function inbox(Request $request, bool $incoming): View
    {
        $viewer = $request->user();
        $profile = $incoming ? CandidateProfile::where('user_id', $viewer->id)->first() : null;
        $filters = $request->validate(['request' => 'nullable|integer|min:1', 'status' => 'nullable|in:pending,accepted,closed,blocked']);
        $status = $filters['status'] ?? null;
        abort_if(! $incoming && $status === 'blocked', 404);
        $query = $incoming ? ContactRequest::receivedBy($viewer) : ContactRequest::sentBy($viewer);
        $latest = (clone $query)->selectRaw("COALESCE(MAX(CASE WHEN status = 'blocked' THEN id END), MAX(id)) as latest_id")->groupBy('sender_id');
        $closed = $incoming ? ['declined', 'closed'] : ['declined', 'closed', 'blocked'];
        $requests = $query->with(['company' => fn ($company) => $company->withExists('publicOpenings'), 'job'])
            ->when($incoming, fn ($q) => $q->with(['sender.roles.permissions', 'sender.permissions', 'company.ownerIdentity', 'company.currentVerification', 'recruiter' => fn ($q) => $q->forRecipient($viewer->id)]),
                fn ($q) => $q->with('profile:id,display_name,handle,headline'))
            ->when($filters['request'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($status, fn ($q) => $q->whereIn('status', $status === 'closed' ? $closed : [$status]))
            ->latest('id')->paginate(12)->withQueryString();
        $latestIds = $incoming ? $latest->whereIn('sender_id', $requests->pluck('sender_id'))->pluck('latest_id') : collect();

        return view('contacts.index', compact('requests', 'profile', 'incoming', 'status', 'latestIds'));
    }

    public function respond(Request $request, int $id, ContactCandidate $service): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:accept,decline,block,unblock'])['action'];
        $service->respond($request->user(), $id, $action);
        $notice = match ($action) {
            'accept' => 'Request accepted. You can now message each other privately.',
            'decline' => 'Contact request declined.',
            'block' => 'Employer blocked across all their companies.',
            'unblock' => 'Employer unblocked. Previous requests remain closed.',
        };

        return to_route('candidate.contacts.index', ['request' => $id])->with('notice', $notice);
    }
}
