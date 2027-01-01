<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\NewHire;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class HireOutcomeController
{
    public function update(Request $request, int $offer): RedirectResponse
    {
        return DB::transaction(function () use ($request, $offer) {
            $viewer = $request->user();
            $hire = NewHire::visibleTo($viewer)->ongoing()->with('offer')->lockForUpdate()->findOrFail($offer);
            $owner = $hire->isOwner($viewer);
            $input = $request->validate([
                'version' => 'required|integer|min:1',
                'action' => 'required|in:withdraw,enable,disable,respond',
            ]);
            $back = to_route('hires.show', $offer);
            if ($hire->version !== (int) $input['version']) {
                return $back->withErrors(['outcome' => 'Start details changed. Review the latest information first.']);
            }

            if ($input['action'] === 'withdraw') {
                abort_if($owner, 403);
                if (! $hire->canWithdraw()) {
                    return $back->withErrors(['outcome' => 'A start has already been recorded. Contact the employer to correct it.']);
                }
                $hire->candidate_withdrew_at = now();
                $hire->version++;
                $hire->saveOrFail();
                NoticeCenter::send(User::findOrFail($hire->offer->owner_id), NoticeTopic::Offers,
                    'Candidate withdrew before starting', 'Open the new hire workspace to review this update.',
                    'hires.show', ['offer' => $offer], "hire-withdrawal-$offer", ['withdrawal' => true]);

                return $back->with('notice', 'You withdrew from this position. Onboarding is closed.');
            }

            $back->withFragment('follow-ups');
            $request->validate(['day' => ['required', 'integer', Rule::in(NewHire::FOLLOW_UP_DAYS)]]);
            $day = $request->integer('day');
            $start = $hire->startDay();
            $today = now($start->timezone)->startOfDay();
            $due = $start->addDays($day);
            $role = $owner ? 'employer' : 'candidate';
            $items = $hire->follow_ups ?? [];
            if (! $hire->started() || $hire->stage !== 'ready' || isset($items[$role][$day]['response'])) {
                return $back->withErrors(['outcome' => 'This follow-up is no longer available.']);
            }

            if ($input['action'] !== 'respond') {
                if ($today->gte($due)) {
                    return $back->withErrors(['outcome' => 'This follow-up date has arrived.']);
                }
                $enabled = $input['action'] === 'enable';
                $items[$role][$day] = ['remind' => $enabled];
                $notice = $enabled ? 'Follow-up reminder enabled.' : 'Follow-up reminder disabled.';
            } else {
                if ($today->lt($due)) {
                    return $back->withErrors(['outcome' => 'This follow-up is not due yet.']);
                }
                $response = $request->validate(['response' => ['required', Rule::in(array_keys(NewHire::RESPONSES))]])['response'];
                $items[$role][$day] = ['response' => $response, 'at' => now()->toIso8601String()];
                $notice = 'Follow-up shared.';
            }

            $hire->follow_ups = $items;
            NewHire::withoutTimestamps(fn () => $hire->saveOrFail());
            if ($input['action'] === 'respond') {
                $recipient = $owner ? $hire->offer->candidate_id : $hire->offer->owner_id;
                NoticeCenter::send(User::findOrFail($recipient), NoticeTopic::Offers, "$day-day follow-up shared",
                    'Open the new hire workspace to see the response.', 'hires.show', ['offer' => $offer],
                    "hire-follow-up-$offer-$role-$day-".$hire->version, ['follow_up' => $day, 'role' => $role, 'version' => $hire->version]);
            }

            return $back->with('notice', $notice);
        }, 3);
    }
}
