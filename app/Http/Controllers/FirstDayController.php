<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\NewHire;
use App\Models\User;
use App\Services\CalendarEvent;
use App\Services\InterviewTimes;
use App\Services\NoticeCenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FirstDayController
{
    public function update(Request $request, int $offer): RedirectResponse
    {
        return DB::transaction(function () use ($request, $offer) {
            $viewer = $request->user();
            $hire = NewHire::visibleTo($viewer)->ongoing()->with('offer')->lockForUpdate()->findOrFail($offer);
            $owner = $hire->isOwner($viewer);
            $back = to_route('hires.show', $offer)->withFragment('first-day');
            $input = $request->validate([
                'action' => 'required|in:share,acknowledge',
                'version' => 'required|integer|min:1',
                'revision' => 'required|integer|min:0',
            ]);
            abort_unless($owner === ($input['action'] === 'share'), 403);
            if ((int) $input['version'] !== $hire->version || (int) $input['revision'] !== $hire->first_day_revision) {
                return $back->withErrors(['plan' => 'The plan changed. Review the latest details and try again.']);
            }

            if ($owner) {
                if (! in_array($hire->stage, ['review', 'ready'], true)) {
                    return $back->withErrors(['plan' => 'Share the current start details first.']);
                }
                $plan = $this->plan($request, $hire);
                if ($hire->first_day_shared_at && $plan === $hire->first_day) {
                    return $back->withErrors(['plan' => 'Change the plan before sharing it again.']);
                }
                $hire->first_day = $plan;
                $hire->first_day_revision++;
                $hire->first_day_shared_at = now();
                $hire->first_day_acknowledged_at = null;
                $title = 'First-day plan ready for review';
            } else {
                if ($hire->stage !== 'ready' || ! $hire->first_day_shared_at || $hire->first_day_acknowledged_at) {
                    return $back->withErrors(['plan' => 'Check the current start details and first-day plan before acknowledging.']);
                }
                $hire->first_day_acknowledged_at = now();
                $title = 'First-day plan acknowledged';
            }
            NewHire::withoutTimestamps(fn () => $hire->saveOrFail());
            $this->notify($hire, $owner, $title, $input['action'].'-'.$hire->first_day_revision,
                ['first_day_revision' => $hire->first_day_revision, 'acknowledged' => ! $owner]);

            return $back->with('notice', $owner ? 'First-day plan shared.' : 'First-day plan acknowledged.');
        }, 3);
    }

    public function checkIn(Request $request, int $offer): RedirectResponse
    {
        return DB::transaction(function () use ($request, $offer) {
            $viewer = $request->user();
            $hire = NewHire::visibleTo($viewer)->ongoing()->with('offer')->lockForUpdate()->findOrFail($offer);
            $owner = $hire->isOwner($viewer);
            $field = $owner ? 'employer_confirmed_at' : 'candidate_confirmed_at';
            $revision = $owner ? 'employer_check_in_revision' : 'candidate_check_in_revision';
            $back = to_route('hires.show', $offer)->withFragment('check-in');
            $data = $request->validate([
                'action' => 'required|in:confirm,undo', 'version' => 'required|integer|min:1',
                'revision' => 'required|integer|min:0',
            ]);
            $confirm = $data['action'] === 'confirm';
            if (! $hire->checkInOpen() || $hire->version !== (int) $data['version']
                || (int) $data['revision'] !== $hire->$revision || $confirm === (bool) $hire->$field) {
                return $back->withErrors(['check_in' => 'Check the latest start details and first-day confirmation before continuing.']);
            }

            $hire->$field = $confirm ? now() : null;
            $hire->$revision++;
            NewHire::withoutTimestamps(fn () => $hire->saveOrFail());
            $title = $confirm ? ($owner ? 'Employer confirmed your start' : 'New hire confirmed their start')
                : 'First-day confirmation withdrawn';
            $this->notify($hire, $owner, $title, 'check-in-'.$revision.'-'.$hire->$revision,
                ['by_owner' => $owner, 'check_in_revision' => $hire->$revision, 'version' => $hire->version]);

            return $back->with('notice', $confirm ? 'Your start confirmation was saved.' : 'Your start confirmation was removed.');
        }, 3);
    }

    private function plan(Request $request, NewHire $hire): array
    {
        $data = $request->validate([
            'arrival_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'overnight' => 'sometimes|boolean',
            'arrival' => 'required|string|max:1000',
            'schedule' => 'required|string|max:2000',
            'dress' => 'nullable|string|max:500',
            'bring' => 'nullable|string|max:1000',
            'provided' => 'nullable|string|max:1000',
        ]);
        $day = $hire->startDay();
        $zone = $day->timezoneName;
        $overnight = $request->boolean('overnight');
        $endDay = $overnight ? $day->addDay() : $day;
        $start = InterviewTimes::unambiguous($day->toDateString().'T'.$data['arrival_time'], $zone);
        $end = InterviewTimes::unambiguous($endDay->toDateString().'T'.$data['end_time'], $zone);
        if (! $start || ! $end) {
            throw ValidationException::withMessages(['arrival_time' => 'Choose times outside the daylight saving clock change.']);
        }
        if ($end->lte($start) || ($overnight && $data['end_time'] > $data['arrival_time'])) {
            throw ValidationException::withMessages(['end_time' => 'Choose an end time after arrival. Select next day for an overnight shift.']);
        }

        return [
            'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(),
            'arrival' => $data['arrival'], 'schedule' => $data['schedule'], 'dress' => $data['dress'] ?? null,
            'bring' => $data['bring'] ?? null, 'provided' => $data['provided'] ?? null,
        ];
    }

    public function question(Request $request, int $offer, ?int $question = null): RedirectResponse
    {
        return DB::transaction(function () use ($request, $offer, $question) {
            $viewer = $request->user();
            $hire = NewHire::visibleTo($viewer)->ongoing()->with('offer')->lockForUpdate()->findOrFail($offer);
            $owner = $hire->isOwner($viewer);
            abort_unless($owner === ($question !== null), 403);
            $back = to_route('hires.show', $offer)->withFragment('questions');

            if ($owner) {
                $item = $hire->questions()->lockForUpdate()->findOrFail($question);
                if ($item->answered_at) {
                    return $back->withErrors(['answer' => 'That question already has a reply.']);
                }
                $item->answer = $request->validate(['answer' => 'required|string|max:1500'])['answer'];
                $item->answered_at = now();
                $item->saveOrFail();
                $title = 'Your first-day question was answered';
            } else {
                $text = $request->validate(['question' => 'required|string|max:750'])['question'];
                if ($hire->questions()->whereNull('answered_at')->get()->contains(fn ($item) => $item->question === $text)) {
                    return $back->withErrors(['question' => 'This question is already waiting for a reply.']);
                }
                $item = $hire->questions()->forceCreate(['question' => $text]);
                $title = 'New first-day question';
            }
            $this->notify($hire, $owner, $title, ($owner ? 'reply-' : 'question-').$item->id,
                ['question' => $item->id, 'answered' => $owner]);

            return $back->with('notice', $owner ? 'Answer shared.' : 'Question sent to the employer.');
        }, 3);
    }

    private function notify(NewHire $hire, bool $fromOwner, string $title, string $event, array $context): void
    {
        $recipient = $fromOwner ? $hire->offer->candidate_id : $hire->offer->owner_id;
        NoticeCenter::send(User::findOrFail($recipient), NoticeTopic::Offers, $title,
            'Sign in to view your private first-day information.', 'hires.show', ['offer' => $hire->getKey()],
            'first-day-'.$hire->getKey().'-'.$event, $context);
    }

    public function calendar(Request $request, int $offer): Response
    {
        $hire = NewHire::visibleTo($request->user())->ongoing()->with('offer')->whereNotNull('first_day_shared_at')
            ->whereIn('stage', ['review', 'ready'])->findOrFail($offer);
        $plan = $hire->first_day;
        $calendar = CalendarEvent::render(
            'New hires', 'first-day-'.$offer, $hire->first_day_revision, $hire->first_day_shared_at,
            CarbonImmutable::parse($plan['start']), CarbonImmutable::parse($plan['end']),
            'First day · '.$hire->offer->terms['title'].' · '.$hire->offer->terms['company'],
            $hire->startDetails()['location'], 'Review your first-day plan at '.route('hires.show', $offer).'#first-day',
        );

        return response($calendar, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="first-day-'.$offer.'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
