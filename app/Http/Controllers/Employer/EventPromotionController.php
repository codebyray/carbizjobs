<?php

namespace App\Http\Controllers\Employer;

use App\Actions\ContactCandidate;
use App\Enums\NoticeTopic;
use App\Models\EventInvitation;
use App\Models\HiringEvent;
use App\Models\ListingView;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Services\SharingKit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EventPromotionController
{
    public function open(Request $request, int $id, string $channel): RedirectResponse
    {
        $event = HiringEvent::publicPage()->find($id);
        if (! $event) {
            return to_route('events.index')->with('notice', 'This event is no longer available. Browse upcoming events.');
        }
        if (! $event->cancelled_at && ListingView::humanRequest($request) && $request->user()?->id !== $event->owner_id && ! $request->user()?->can('admin.access')) {
            $visits = $request->session()->get('event_shares', []);
            $key = $id.'-'.$channel;
            $day = now()->toDateString();
            if (($visits[$key]['day'] ?? null) !== $day) {
                DB::table('event_share_totals')->upsert([['hiring_event_id' => $id, 'channel' => $channel, 'visits' => 1]],
                    ['hiring_event_id', 'channel'], ['visits' => DB::raw('visits + 1')]);
            }
            unset($visits[$key]);
            $visits[$key] = ['day' => $day, 'at' => now()->timestamp, 'event' => $id, 'channel' => $channel];
            $request->session()->put('event_shares', array_slice($visits, -50, null, true));
        }

        return redirect()->to($event->publicUrl())->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function show(Request $request, int $id): Response
    {
        $owner = $request->user();
        $event = HiringEvent::ownedBy($owner)->visible()->where('starts_at', '>', now())->findOrFail($id);
        $source = $request->validate(['audience' => 'sometimes|in:contacts,community,interests'])['audience'] ?? 'contacts';
        $art = SharingKit::assets($event->company, HiringEvent::CHANNELS, $event->shareUrl(...)) + [
            'kind' => 'event', 'id' => $id, 'title' => $event->title, 'schedule' => $event->schedule(),
            'location' => $event->format === 'virtual' ? 'Virtual event' : implode(' · ', array_filter([$event->venue, $event->location()])),
        ];
        $visits = DB::table('event_share_totals')->where('hiring_event_id', $id)->pluck('visits', 'channel');
        $signups = $event->confirmed()->whereNotNull('source')->groupBy('source')->selectRaw('source, count(*) as total')->pluck('total', 'source');
        $recipients = null;
        if (! $event->registrationClosed() && $owner->can(EventInvitation::PERMISSIONS) && ! $owner->messagingPauseUntil()) {
            $recipients = EventInvitation::audience($event, $owner, $source)->latest('id')->paginate(12)->withQueryString()->fragment('invite');
        }

        return response()->view('employer.events.promote', compact('event', 'art', 'visits', 'signups', 'recipients', 'source'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function invite(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([
            'revision' => 'required|integer|min:1', 'audience' => 'required|in:contacts,community,interests',
            'recipients' => 'required|array|list|min:1|max:5', 'recipients.*' => 'integer|min:1|distinct',
            'message' => ['nullable', 'string', 'min:20', 'max:500', ContactCandidate::NO_CONTACT_DETAILS],
        ], ['message.not_regex' => 'Leave out links, phone numbers and email addresses.']);
        DB::transaction(function () use ($request, $input, $id) {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($owner->can(['employer-portal', ...HiringEvent::PERMISSIONS, ...EventInvitation::PERMISSIONS]) && ! $owner->messagingPauseUntil(), 403);
            $event = HiringEvent::ownedBy($owner)->visible()->lockForUpdate()->findOrFail($id);
            if ($event->registrationClosed() || $event->revision !== (int) $input['revision']) {
                throw ValidationException::withMessages(['event' => 'Registration closed or the event changed. Review the event before inviting candidates.']);
            }
            foreach (['hourly_limit' => now()->subHour(), 'daily_limit' => now()->subDay()] as $key => $since) {
                if (EventInvitation::where('sender_id', $owner->id)->where('created_at', '>', $since)->count() + count($input['recipients']) > config('recruiting.'.$key)) {
                    throw ValidationException::withMessages(['limit' => 'This batch would exceed your event invitation limit. Select fewer people or try later.']);
                }
            }
            $contacts = $input['audience'] === 'contacts';
            $records = EventInvitation::audience($event, $owner, $input['audience'])->whereKey($input['recipients'])->orderBy('id')->lockForUpdate()->get();
            $targets = $records->keyBy(fn ($row) => $contacts ? $row->profile->user_id : $row->user_id);
            if ($targets->count() !== count($input['recipients'])) {
                throw ValidationException::withMessages(['recipients' => 'One or more candidates are unavailable or already invited. Review the list and try again.']);
            }
            foreach ($targets as $userId => $row) {
                $invite = $event->invitations()->forceCreate([
                    'sender_id' => $owner->id, 'user_id' => $userId, 'message' => $input['message'] ?? null,
                    match ($input['audience']) {
                        'contacts' => 'contact_request_id',
                        'interests' => 'candidate_interest_id',
                        'community' => 'general_application_id',
                    } => $row->id,
                ]);
                NoticeCenter::send(User::findOrFail($userId), NoticeTopic::EventInvitations, 'Hiring event invitation',
                    $event->company->name.' invited you to '.$event->title.'. Review the event in My events.',
                    'candidate.events.index', [], 'event-invitation-'.$invite->id, ['invite' => $invite->id]);
            }
        }, 3);

        return redirect()->to(route('employer.events.promote', [$id, 'audience' => $input['audience']]).'#invite')->with('notice', 'Invitations sent.');
    }

    public function dismiss(Request $request, int $invite): RedirectResponse
    {
        $invitation = EventInvitation::pendingFor($request->user())->findOrFail($invite);
        $invitation->dismissed_at = now();
        $invitation->save();

        return to_route('candidate.events.index')->with('notice', 'Invitation dismissed.');
    }
}
