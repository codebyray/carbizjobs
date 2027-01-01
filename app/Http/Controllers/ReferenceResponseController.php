<?php

namespace App\Http\Controllers;

use App\Actions\ContactCandidate;
use App\Enums\NoticeTopic;
use App\Models\ProfessionalReference;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ReferenceResponseController
{
    public function open(Request $request, string $token): RedirectResponse
    {
        $digest = hash('sha256', $token);
        $reference = ProfessionalReference::accessible($digest)->first();
        if (! $reference) {
            return to_route('reference.done');
        }

        // Get the bearer token out of the address bar before displaying any form.
        $request->session()->put('reference.'.$reference->id, ['digest' => $digest, 'until' => now()->addMinutes(30)->timestamp]);

        return to_route('reference.show', $reference);
    }

    private function current(Request $request, int $id, bool $lock = false): ?ProfessionalReference
    {
        $grant = $request->session()->get('reference.'.$id);
        if (! $grant || $grant['until'] <= now()->timestamp) {
            return null;
        }

        return ProfessionalReference::accessible($grant['digest'])->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
    }

    public function show(Request $request, int $id): View
    {
        return view('references.reply', ['reference' => $this->current($request, $id)]);
    }

    public function respond(Request $request, int $id): RedirectResponse
    {
        $reference = $this->current($request, $id);
        abort_unless($reference, 404);
        $action = $request->validate(['action' => ['required', Rule::in($reference->status === 'received' ? ['withdraw'] : ['submit', 'decline'])]])['action'];
        $data = [];
        if ($action === 'submit') {
            abort_if($request->user()?->id === $reference->profile->user_id, 403);
            $data = $request->validate([
                'name' => ['required', 'string', 'max:80', ContactCandidate::NO_CONTACT_DETAILS],
                'title' => ['required', 'string', 'max:100', ContactCandidate::NO_CONTACT_DETAILS],
                'company' => ['nullable', 'string', 'max:120', ContactCandidate::NO_CONTACT_DETAILS],
                'relationship' => ['required', Rule::in(array_keys(ProfessionalReference::RELATIONSHIPS))],
                'body' => ['required', 'string', 'min:40', 'max:2000', ContactCandidate::NO_CONTACT_DETAILS],
                'consent' => 'accepted',
            ], ['not_regex' => 'Please leave out contact details and links.']);
            unset($data['consent']);
        }

        DB::transaction(function () use ($request, $id, $action, $data) {
            $reference = $this->current($request, $id, true);
            abort_unless($reference && ($reference->status === 'received') === ($action === 'withdraw'), 404);
            if ($action === 'submit') {
                $reference->statement = $data;
                $reference->status = 'received';
                $reference->consented_at = now();
                $reference->mailLink();
            } else {
                $reference->close($action === 'withdraw' ? 'withdrawn' : 'declined');
            }
            NoticeCenter::send($reference->profile->user, NoticeTopic::References, 'Professional reference update',
                'A reference request was '.$reference->status.'. View your references for details.', 'candidate.references.index',
                [], $reference->status.'-'.$id, ['reference' => $id, 'status' => $reference->status]);
        });

        $request->session()->forget('reference.'.$id);

        return to_route('reference.done')->with('notice', match ($action) {
            'submit' => 'Reference submitted. Check your email for the withdrawal link.',
            'decline' => 'Request declined.',
            'withdraw' => 'Reference withdrawn. Employer access has ended.',
        });
    }
}
