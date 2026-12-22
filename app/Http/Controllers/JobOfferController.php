<?php

namespace App\Http\Controllers;

use App\Models\JobOffer;
use App\Models\User;
use App\Services\OfferLetters;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class JobOfferController
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $pending = $request->query('view') === 'pending';
        $offers = JobOffer::visibleTo($viewer)->whereNull('superseded_at')
            ->when($pending, fn ($q) => $q->pending())
            ->orderByRaw("case when status = 'pending' and expires_at > ? then 0 else 1 end", [now()])
            ->latest('id')->paginate(12)->withQueryString();

        return view('offers.index', compact('offers', 'viewer', 'pending'));
    }

    public function show(Request $request, int $offer): View
    {
        $viewer = $request->user();
        $letter = JobOffer::visibleTo($viewer)->findOrFail($offer);
        $history = $letter->versions()->visibleTo($viewer)->latest('revision')
            ->get(['id', 'revision', 'status', 'created_at', 'expires_at', 'resolved_at', 'superseded_at']);
        $owner = $letter->owner_id === $viewer->id;

        return view('offers.show', compact('letter', 'owner', 'history'));
    }

    public function create(Request $request, string $source, int $entry): View|RedirectResponse
    {
        $owner = $request->user();
        $letter = OfferLetters::target($owner, $source, $entry);
        if (! $letter->previous && $existing = $letter->versions()->whereNull('superseded_at')->first()) {
            abort_unless(JobOffer::visibleTo($owner)->whereKey($existing->id)->exists(), 404);

            return to_route('offers.show', $existing);
        }

        $identity = OfferLetters::identity($letter, $owner);
        $fields = OfferLetters::defaults($letter);

        return view('offers.create', compact('letter', 'identity', 'fields'));
    }

    public function prepare(Request $request, string $source, int $entry): View|RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:preview,edit,send'])['action'];
        $fields = OfferLetters::validate($request);

        return DB::transaction(function () use ($request, $source, $entry, $action, $fields) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $letter = OfferLetters::target($owner, $source, $entry);
            $identity = OfferLetters::identity($letter, $owner);
            if ($action === 'edit') {
                return view('offers.create', compact('letter', 'identity', 'fields'));
            }
            $signature = OfferLetters::preview($letter, $identity, $fields);
            if ($action === 'preview') {
                return view('offers.preview', compact('letter', 'fields', 'signature'));
            }

            $request->validate(['signature' => 'required|string', 'disclose' => $identity['confidential'] ? 'accepted' : 'nullable']);
            if (! hash_equals($signature, $request->input('signature'))
                || (! $letter->previous && $letter->versions()->lockForUpdate()->exists())) {
                throw ValidationException::withMessages(['offer' => 'The offer changed. Review the latest version before sending.']);
            }
            if ($letter->previous) {
                $letter->previous->superseded_at = now();
                $letter->previous->saveOrFail();
            }
            $letter->saveOrFail();
            $letter->sendNotice();

            return to_route('offers.show', $letter)->with('notice', 'Job offer sent privately.');
        }, 3);
    }

    public function respond(Request $request, int $offer): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:accept,decline,withdraw'])['action'];
        $status = match ($action) {
            'accept' => 'accepted', 'decline' => 'declined', 'withdraw' => 'withdrawn',
        };
        DB::transaction(function () use ($request, $offer, $status) {
            $viewer = $request->user();
            $letter = JobOffer::visibleTo($viewer)->lockForUpdate()->findOrFail($offer);
            abort_unless(($letter->owner_id === $viewer->id) === ($status === 'withdrawn'), 403);
            if ($letter->state() !== 'pending') {
                throw ValidationException::withMessages(['offer' => 'This version is no longer open. Check the latest offer before responding.']);
            }
            $letter->status = $status;
            $letter->resolved_at = now();
            $letter->saveOrFail();
            $letter->sendNotice();
        }, 3);

        return to_route('offers.show', $offer)->with('notice', 'Job offer '.$status.'.');
    }
}
