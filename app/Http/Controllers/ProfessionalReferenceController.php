<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\CandidateProfile;
use App\Models\ProfessionalReference;
use App\Models\ProfessionalReferenceShare;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProfessionalReferenceController
{
    public function index(Request $request): View
    {
        $profile = CandidateProfile::where('user_id', $request->user()->id)->first();
        $contacts = $profile ? $profile->contactRequests()->professionalConnection()->with('company:id,name')->get() : collect();
        $references = ProfessionalReference::ownedBy($request->user())->where('status', '!=', 'removed')
            ->with(['shares' => fn ($shares) => $shares->where('expires_at', '>', now())->with('contact.company:id,name')])
            ->latest('updated_at')->get();

        return view('references.index', compact('profile', 'contacts', 'references'));
    }

    public function shared(Request $request): View
    {
        $shares = ProfessionalReferenceShare::readableBy($request->user())
            ->with(['contact.company:id,name', 'reference.profile:id,display_name,handle'])
            ->latest('id')->paginate(10);

        return view('references.shared', compact('shares'));
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate(['email' => 'required|string|email:rfc|max:254', 'permission' => 'accepted']);
        $user = $request->user();
        $email = Str::lower($input['email']);

        DB::transaction(function () use ($email, $user) {
            $profile = CandidateProfile::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $existing = ProfessionalReference::where('candidate_profile_id', $profile->id);
            if ((clone $existing)->where('status', '!=', 'removed')->count() >= ProfessionalReference::LIMIT) {
                throw ValidationException::withMessages(['email' => 'Remove an old request before adding another reference.']);
            }
            $key = hash_hmac('sha256', $email, config('app.key'));
            if ($existing->where('email_key', $key)->where(fn ($q) => $q->whereIn('status', ['pending', 'received'])
                ->orWhere('updated_at', '>', now()->subDays(30)))->exists()) {
                throw ValidationException::withMessages(['email' => 'This person already has a request or reference. Wait 30 days after closing one to ask again.']);
            }
            $reference = new ProfessionalReference;
            $reference->profile()->associate($profile);
            $reference->email = $email;
            $reference->email_key = $key;
            $reference->requested_for = $profile->display_name;
            $this->invite($user, $reference);
        });

        return to_route('candidate.references.index')->with('notice', 'Reference invitation queued.');
    }

    private function invite(User $user, ProfessionalReference $reference): void
    {
        if (Str::lower($user->email) === $reference->email) {
            throw ValidationException::withMessages(['email' => 'Choose someone other than yourself.']);
        }
        if ($reference->profile->contactRequests()->where('status', 'blocked')
            ->whereHas('sender', fn ($sender) => $sender->where('email', $reference->email))->exists()) {
            throw ValidationException::withMessages(['email' => 'This address is unavailable for reference requests.']);
        }
        if ($user->messagingPauseUntil() || ProfessionalReference::ownedBy($user)->where('invited_at', '>', now()->subDay())->count() >= 5) {
            throw ValidationException::withMessages(['email' => 'Invitations are paused. You can send up to five in 24 hours.']);
        }
        if ($reference->invitations >= 3 || $reference->invited_at?->gt(now()->subDays(2))) {
            throw ValidationException::withMessages(['email' => 'You can resend twice, at least 48 hours apart.']);
        }
        $reference->mailLink();
    }

    public function manage(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:resend,remove,share,revoke',
            'contact' => 'required_if:action,share|integer|min:1', 'share' => 'required_if:action,revoke|integer|min:1',
            'state' => 'required|string']);
        $notice = DB::transaction(function () use ($request, $id, $input) {
            $profile = CandidateProfile::where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $reference = ProfessionalReference::where('candidate_profile_id', $profile->id)
                ->where('status', '!=', 'removed')->lockForUpdate()->findOrFail($id);
            if ($reference->state() !== $input['state']) {
                throw ValidationException::withMessages(['state' => 'This reference changed. Please review it again.']);
            }

            if ($input['action'] === 'remove') {
                $reference->close('removed');

                return 'Reference removed and access revoked.';
            }
            if ($input['action'] === 'resend') {
                abort_unless($reference->status === 'pending', 404);
                $this->invite($request->user(), $reference);

                return 'New invitation queued. The previous link has expired.';
            }

            abort_unless($reference->status === 'received' && $reference->consented_at, 404);
            if ($input['action'] === 'revoke') {
                $reference->shares()->findOrFail($input['share'])->delete();

                return 'Employer access revoked.';
            }

            $contact = $profile->contactRequests()->professionalConnection()->lockForUpdate()->findOrFail($input['contact']);
            $existing = $reference->shares()->where('contact_request_id', $contact->id)->first();
            if ($existing?->expires_at->isFuture()) {
                throw ValidationException::withMessages(['contact' => 'This employer already has access.']);
            }
            $existing?->delete();
            $share = new ProfessionalReferenceShare;
            $share->contact()->associate($contact);
            $share->expires_at = now()->addDays(ProfessionalReference::SHARE_DAYS);
            $reference->shares()->save($share);
            NoticeCenter::send($contact->sender, NoticeTopic::References, 'Professional reference shared',
                'A connected candidate shared a private reference with you.', 'employer.references.index',
                [], 'shared-'.$share->id, ['share' => $share->id]);

            return 'Reference shared with '.$contact->company->name.'.';
        });

        return to_route('candidate.references.index')->with('notice', $notice);
    }
}
