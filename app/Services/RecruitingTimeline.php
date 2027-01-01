<?php

namespace App\Services;

use App\Enums\ApplicationTemplate;
use App\Models\ApplicationSubmission;
use App\Models\ContactRequest;
use App\Models\InterviewScorecard;
use App\Models\JobInvitation;
use App\Models\PipelineEntry;
use App\Models\PrivateMessage;
use App\Models\SavedCandidate;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

final class RecruitingTimeline
{
    private const PER_PAGE = 20;

    private Collection $events;

    private string $type;

    private string $direction;

    private int $limit;

    // The record controller resolves each source with its own access scope, even on a shared card.
    public function forRecord(Request $request, ?ApplicationSubmission $entry, ?PipelineEntry $card, ?SavedCandidate $saved, Collection $meetings, Collection $offers): array
    {
        $viewer = $request->user();
        $owner = $saved !== null || ($entry?->owner_id ?? $card->user_id) === $viewer->id;
        $types = ['all' => 'All activity'];
        if ($saved) {
            $types['shortlist'] = 'Shortlist';
        }
        if ($entry) {
            $types['application'] = 'Application';
        }
        if ($owner) {
            $types['contact'] = 'Contact requests';
            if (! $saved && $viewer->can(JobInvitation::PERMISSIONS)) {
                $types['invitations'] = 'Job invitations';
            }
            if ($viewer->can('use-messages')) {
                $types['messages'] = 'Messages';
            }
            if (! $saved) {
                $types += ['interviews' => 'Interviews', 'feedback' => 'Feedback', 'decisions' => 'Offers & decisions'];
            }
        }
        if ($card) {
            $types += ['pipeline' => 'Pipeline', 'team' => 'Team notes', 'tasks' => 'Team tasks', 'evaluations' => 'Evaluations', 'private' => 'My private notes'];
        }

        $this->events = collect();
        $type = $request->query('type', 'all');
        abort_unless(is_string($type) && isset($types[$type]), 404);
        $this->type = $type;
        $order = $request->query('order') === 'oldest' ? 'oldest' : 'newest';
        $this->direction = $order === 'oldest' ? 'asc' : 'desc';
        $page = Paginator::resolveCurrentPage();
        abort_if($page > intdiv(PHP_INT_MAX - 1, self::PER_PAGE), 404);
        // Only the first N rows of each long stream can land on the first N rows of the merge.
        $this->limit = $page * self::PER_PAGE + 1;

        if ($saved) {
            $this->add($saved->created_at, 'shortlist', 'Candidate saved', 'Only you');
        }
        if ($entry) {
            $this->application($entry, $owner);
        }
        if ($owner) {
            $candidate = $entry?->user_id ?? $saved?->profile->user_id ?? $card?->profile?->user_id;
            if ($candidate && isset($types['invitations']) && $this->includes('invitations')) {
                $invite = JobInvitation::forPosition($viewer, $candidate, $entry?->job_listing_id ?? $card->job_listing_id)->first();
                if ($invite) {
                    $url = route('employer.invitations.index', ['invitation' => $invite->id]);
                    $this->add($invite->created_at, 'invitations', 'Invitation to apply sent', 'Job #'.$invite->job_listing_id, $url, 'View invitation');
                    $this->add($invite->responded_at, 'invitations', 'Job invitation '.$invite->status, 'Job #'.$invite->job_listing_id, $url, 'View invitation');
                }
            }
            if ($candidate && $this->includes('contact', 'messages')) {
                $this->contacts($viewer, $candidate, $entry?->listing->employer_id ?? $card?->employer_id);
            }
            if (($meetings->isNotEmpty() || $entry?->rejected_at) && $this->includes('interviews', 'feedback')) {
                $this->interviews($meetings, $entry);
            }
            if ($this->includes('decisions')) {
                $this->decisions($entry, $offers);
            }
        }
        if ($card && $this->includes('pipeline', 'private', 'team', 'tasks', 'evaluations')) {
            $this->pipeline($viewer, $card);
        }

        // Preserve insertion order for milestones within the same second, reversing ties too.
        $sorted = $this->events->sortBy('at');
        $items = ($order === 'oldest' ? $sorted : $sorted->reverse())->values()
            ->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE + 1);
        $events = new Paginator($items, self::PER_PAGE, $page, [
            'path' => $request->url(), 'fragment' => 'activity',
            'query' => ['tab' => 'activity', 'type' => $type, 'order' => $order],
        ]);

        return compact('types', 'type', 'order', 'events');
    }

    private function includes(string ...$types): bool
    {
        return $this->type === 'all' || in_array($this->type, $types, true);
    }

    private function add(?CarbonInterface $at, string $type, string $title, string $context, ?string $url = null, string $action = 'View application', ?string $note = null): void
    {
        if ($at && $this->includes($type)) {
            $this->events->push(compact('at', 'type', 'title', 'context', 'url', 'action', 'note'));
        }
    }

    private function application(ApplicationSubmission $entry, bool $owner): void
    {
        $inbox = route('employer.applicants.index', ['application' => $entry->id]);
        $this->add($entry->created_at, 'application', 'Application submitted', 'Quick Apply', $inbox);
        $this->add($entry->reviewed_at, 'application', 'Application reviewed', 'Quick Apply', $inbox);
        if (! $owner || ! $this->includes('messages', 'interviews')) {
            return;
        }
        $updates = $entry->communications()->orderBy('id')->get(['kind', 'created_at', 'answered_at']);
        foreach ($updates as $update) {
            if ($update->kind === ApplicationTemplate::Rejection) {
                continue;
            }
            $invite = $update->kind === $entry->invitation;
            $this->add($update->created_at, $invite ? 'interviews' : 'messages',
                $update->kind === ApplicationTemplate::Question ? 'Information requested' : $update->kind->label().($invite ? ' invitation sent' : ''), 'Application update', $inbox);
            $this->add($update->answered_at, 'messages', 'Candidate replied', 'Application update', $inbox);
        }
        if ($entry->invited_at && ! $updates->contains('kind', $entry->invitation)) {
            $this->add($entry->invited_at, 'interviews', $entry->invitation->label().' invitation sent', 'Quick Apply', $inbox);
        }
        $this->add($entry->replied_at, 'interviews', $entry->interview_reply === 'interested'
            ? 'Candidate expressed interest' : 'Candidate declined invitation', 'Quick Apply', $inbox);
    }

    private function contacts(User $viewer, int $candidate, ?int $company): void
    {
        $requests = ContactRequest::sentBy($viewer)->whereHas('profile', fn ($q) => $q->where('user_id', $candidate))
            ->when($company, fn ($query) => $query->where('employer_id', $company))
            ->with('company:id,name')->orderBy('id')->get(['id', 'employer_id', 'created_at', 'responded_at', 'status']);
        foreach ($requests as $contact) {
            $url = route('employer.contacts.index', ['request' => $contact->id]);
            $this->add($contact->created_at, 'contact', 'Contact request sent', $contact->company->name, $url, 'View request');
            $this->add($contact->responded_at, 'contact', 'Contact request '.strtolower($contact->label(false)), $contact->company->name, $url, 'View request');
        }
        if ($requests->isEmpty() || ! $this->includes('messages') || ! $viewer->can('use-messages')) {
            return;
        }

        // Messages belong to a company conversation. Never fetch bodies or mark them read here.
        $threads = $requests->keyBy('id');
        $messages = PrivateMessage::whereIn('contact_request_id', ContactRequest::conversationsFor($viewer)
            ->whereKey($threads->keys())->select('id'))
            ->orderBy('created_at', $this->direction)->orderBy('id', $this->direction)->limit($this->limit)
            ->get(['contact_request_id', 'sender_id', 'created_at']);
        foreach ($this->chronological($messages) as $message) {
            $thread = $threads[$message->contact_request_id];
            $this->add($message->created_at, 'messages', $message->sender_id === $viewer->id ? 'Message sent' : 'Message received',
                'Company conversation · '.$thread->company->name, route('messages.show', $thread), 'Open conversation');
        }
    }

    private function chronological(Collection $rows): Collection
    {
        return $this->direction === 'asc' ? $rows : $rows->reverse();
    }

    private function interviews(Collection $meetings, ?ApplicationSubmission $entry): void
    {
        $history = InterviewHistory::events($meetings, $entry);
        $recorded = $history->where('action', 'propose')->keyBy('interview_id');
        $visible = $meetings->keyBy('id');
        foreach ($meetings->reverse() as $meeting) {
            if (! $recorded->has($meeting->id)) {
                // Older interviews have no dated scheduling history.
                $this->add($meeting->created_at, 'interviews', 'Interview created',
                    $meeting->roundLabel().' · Current status · '.$meeting->outcome(), route('interviews.show', $meeting), 'View interview');
            }
        }
        foreach ($history as $change) {
            $url = $visible->has($change->interview_id) ? route('interviews.show', $change->interview_id) : null;
            $this->add($change->at, 'interviews', $change->title, $change->details, $url, 'View interview');
        }
        foreach ($meetings->reverse() as $meeting) {
            $this->add($meeting->recorded_at, 'interviews', 'Attendance recorded · '.$meeting->outcome(),
                $meeting->roundLabel().' · Owner only', route('interviews.show', $meeting), 'View interview');
        }

        $completed = $meetings->filter(fn ($meeting) => $meeting->canRecord() && $meeting->attendance === 'completed')->keyBy('id');
        if ($completed->isEmpty() || ! $this->includes('feedback')) {
            return;
        }
        $cards = InterviewScorecard::whereIn('interview_id', $completed->keys())->whereNotNull('submitted_at')
            ->with('reviewer:id,name')->orderBy('id')->get(['interview_id', 'reviewer_id', 'submitted_at']);
        foreach ($cards as $card) {
            $meeting = $completed[$card->interview_id];
            $this->add($card->submitted_at, 'feedback', 'Scorecard submitted', $meeting->roundLabel().' · '.($card->reviewer?->name ?? 'Former reviewer'),
                route('interviews.scorecards.show', $meeting), 'View scorecard');
        }
    }

    private function decisions(?ApplicationSubmission $entry, Collection $offers): void
    {
        foreach ($offers->reverse() as $offer) {
            $url = route('offers.show', $offer);
            $label = 'Offer '.$offer->revision;
            $this->add($offer->created_at, 'decisions', $offer->revision === 1 ? 'Job offer sent' : 'Revised offer sent', $label, $url, 'View offer');
            $this->add($offer->resolved_at, 'decisions', 'Offer '.$offer->status, $label, $url, 'View offer');
            if ($offer->state() === 'expired') {
                $this->add($offer->expires_at, 'decisions', 'Offer expired', $label, $url, 'View offer');
            }
            $this->add($offer->hired_at, 'decisions', 'Hire confirmed', $label, $url, 'View offer');
        }
        if ($entry) {
            $inbox = route('employer.applicants.index', ['application' => $entry->id]);
            $this->add($entry->rejected_at, 'decisions', 'Not selected', 'Application decision', $inbox);
            if (! $offers->contains(fn ($offer) => $offer->hired_at !== null)) {
                $this->add($entry->hired_at, 'decisions', 'Hire confirmed', 'Quick Apply', $inbox);
            }
        }
    }

    private function pipeline(User $viewer, PipelineEntry $card): void
    {
        $rows = $card->activities()->readableBy($viewer)
            ->when($this->type === 'pipeline', fn ($query) => $query->whereNull('note')->whereNull('task_action'))
            ->when($this->type === 'tasks', fn ($query) => $query->whereNotNull('task_action'))
            ->when($this->type === 'evaluations', fn ($query) => $query->whereNotNull('recommendation'))
            ->when(in_array($this->type, ['private', 'team'], true), fn ($query) => $query
                ->whereNotNull('note')->whereNull('recommendation')->where('team_note', $this->type === 'team'))
            ->with(['actor:id,name', 'assignee:id,name', 'task:id,title', 'mentions:id,name'])
            ->orderBy('created_at', $this->direction)->orderBy('id', $this->direction)->limit($this->limit)->get();
        foreach ($this->chronological($rows) as $row) {
            $actor = $row->automatic ? 'Automatic stage update' : ($row->actor?->name ?? 'Former user');
            if ($row->task_action) {
                $this->add($row->created_at, 'tasks', $row->taskLabel(), $actor.' · Hiring team',
                    route('employer.pipeline.record', ['id' => $card->id, 'tab' => 'team']), 'View team tasks', $row->task?->title);

                continue;
            }
            if ($row->note !== null) {
                $context = $row->team_note ? $actor.' · Hiring team' : 'Only you';
                if ($row->mentions->isNotEmpty()) {
                    $context .= ' · '.$row->mentionNames();
                }
                $this->add($row->created_at, $row->recommendation ? 'evaluations' : ($row->team_note ? 'team' : 'private'),
                    $row->noteLabel(), $context, note: $row->note);

                continue;
            }
            $title = match (true) {
                $row->assignment => $row->assignee ? 'Assigned to '.$row->assignee->name : 'Assignment cleared',
                (bool) $row->follow_up_action => 'Follow-up '.$row->follow_up_action.' · '.$row->follow_up_on->format('M j, Y'),
                $row->previous_stage !== null => $row->previous_stage->label().' → '.$row->stage->label(),
                default => 'Added to '.$row->stage->label(),
            };
            $this->add($row->created_at, 'pipeline', $title, $actor.' · Hiring team');
        }
    }
}
