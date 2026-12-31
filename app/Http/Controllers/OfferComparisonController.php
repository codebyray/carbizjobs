<?php

namespace App\Http\Controllers;

use App\Models\JobOffer;
use App\Models\OfferComparisonItem;
use App\Models\User;
use App\Services\OfferComparison;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OfferComparisonController
{
    private function letters(User $candidate): Builder
    {
        return JobOffer::visibleTo($candidate)->where('candidate_id', $candidate->id)
            ->whereNull('superseded_at')->undecidedOrAccepted();
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $items = OfferComparisonItem::ownedBy($user)->orderBy('id')->get();
        $letters = $this->letters($user)->latest('id')->get()->keyBy('id');
        $options = $items->map(fn ($item) => OfferComparison::option($item, $letters->get($item->job_offer_id)));
        $available = $letters->except($items->pluck('job_offer_id')->filter()->all());

        return view('offers.compare.index', compact('options', 'available'));
    }

    public function create(): View
    {
        return view('offers.compare.editor', ['item' => new OfferComparisonItem, 'letter' => null,
            'fields' => ['basis' => 'hourly'] + OfferComparison::DEFAULTS]);
    }

    public function edit(Request $request, int $item): View
    {
        $user = $request->user();
        $entry = OfferComparisonItem::ownedBy($user)->findOrFail($item);
        $letter = $entry->job_offer_id ? $this->letters($user)->findOrFail($entry->job_offer_id) : null;

        return view('offers.compare.editor', OfferComparison::option($entry, $letter));
    }

    public function addLetter(Request $request): RedirectResponse
    {
        $id = $request->validate(['offer_id' => 'required|integer|min:1'])['offer_id'];

        return $this->add($request->user(), [], (int) $id);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->add($request->user(), $this->details($request));
    }

    private function add(User $user, array $details, ?int $letterId = null): RedirectResponse
    {
        $added = DB::transaction(function () use ($user, $details, $letterId) {
            User::lockForUpdate()->findOrFail($user->id);
            if ($letterId !== null) {
                $this->letters($user)->lockForUpdate()->findOrFail($letterId);
            }
            $items = OfferComparisonItem::ownedBy($user)->lockForUpdate()->get(['job_offer_id']);
            if ($letterId && $items->contains('job_offer_id', $letterId)) {
                return false;
            }
            if ($items->count() >= OfferComparisonItem::LIMIT) {
                throw ValidationException::withMessages(['offer' => 'Remove an option before adding another.'])
                    ->redirectTo(route('offers.compare'));
            }

            $entry = new OfferComparisonItem;
            $entry->user_id = $user->id;
            $entry->job_offer_id = $letterId;
            $entry->details = $details;
            $entry->saveOrFail();

            return true;
        }, 3);

        return to_route('offers.compare')->with('notice', $added ? 'Added to your private comparison.' : 'Already in your comparison.');
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        DB::transaction(function () use ($request, $item) {
            $entry = $this->lockedItem($request, $item);
            $letter = $entry->job_offer_id ? $this->letters($request->user())->lockForUpdate()->findOrFail($entry->job_offer_id) : null;
            $entry->details = $this->details($request, $letter);
            $entry->revision++;
            $entry->saveOrFail();
        }, 3);

        return to_route('offers.compare')->with('notice', 'Private comparison saved.');
    }

    public function destroy(Request $request, int $item): RedirectResponse
    {
        DB::transaction(fn () => $this->lockedItem($request, $item)->delete(), 3);

        return to_route('offers.compare')->with('notice', 'Removed from your comparison.');
    }

    private function lockedItem(Request $request, int $id): OfferComparisonItem
    {
        $entry = OfferComparisonItem::ownedBy($request->user())->lockForUpdate()->findOrFail($id);
        if ($entry->revision !== $request->integer('revision')) {
            throw ValidationException::withMessages(['revision' => 'This comparison changed. Review the latest version before editing.'])
                ->redirectTo(route('offers.compare'));
        }

        return $entry;
    }

    private function details(Request $request, ?JobOffer $letter = null): array
    {
        $basis = $letter ? $letter->terms['fields']['basis'] : $request->post('basis');
        $dollars = 'nullable|numeric|decimal:0,2|between:0,99999999.99';
        $rules = [
            'hours' => 'required|numeric|decimal:0,2|between:1,168',
            'weeks' => 'required|integer|between:1,52',
            'bonus' => $dollars,
            'benefit_value' => $dollars,
            'expenses' => $dollars,
            'days' => 'required|integer|between:0,7',
            'miles' => 'nullable|numeric|decimal:0,2|between:0,2000',
            'per_mile' => 'nullable|numeric|decimal:0,2|between:0,100',
            'parking' => 'nullable|numeric|decimal:0,2|between:0,1000',
            'minutes' => 'nullable|integer|between:0,1440',
            'notes' => 'nullable|string|max:3000',
        ];
        if (! $letter) {
            $rules += [
                'title' => 'required|string|max:150', 'company' => 'required|string|max:150',
                'basis' => ['required', Rule::in(array_keys(OfferComparison::BASES))],
                'amount' => 'exclude_if:basis,commission|required|numeric|decimal:0,2|between:0.01,99999999.99',
                'location' => 'nullable|string|max:250', 'schedule' => 'nullable|string|max:250',
                'benefits' => 'nullable|string|max:3000', 'pay_details' => 'nullable|string|max:1500',
            ];
        }
        if ($basis === 'flat_rate') {
            $rules['flagged'] = $rules['guarantee'] = 'nullable|numeric|decimal:0,2|between:0,300';
        }
        if (in_array($basis, ['commission', 'base_plus_commission'], true)) {
            $rules['commission'] = $dollars;
        }

        return validator($request->post(), $rules)->validate();
    }
}
