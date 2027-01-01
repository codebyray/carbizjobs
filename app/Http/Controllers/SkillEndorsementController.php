<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\SkillEndorsement;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SkillEndorsementController
{
    public function candidate(Request $request): View
    {
        $profile = CandidateProfile::where('user_id', $request->user()->id)->first();
        $skills = $profile ? SkillEndorsement::skills($profile) : [];
        $contacts = $profile ? $profile->contactRequests()->professionalConnection()->with('company:id,name')->latest('id')->get() : collect();
        $records = $profile ? SkillEndorsement::forProfile($profile)->with('contact.company:id,name')
            ->with(['disputes' => fn ($q) => $q->where('requester_id', $request->user()->id)->select('id', 'skill_endorsement_id')])
            ->when($request->has('endorsement'), fn ($q) => $q->whereKey($request->integer('endorsement')))
            ->where('status', '!=', 'removed')->latest('updated_at')->latest('id')->paginate(12) : null;

        return view('endorsements.candidate', compact('profile', 'contacts', 'skills', 'records'));
    }

    public function employer(Request $request): View
    {
        // Allow withdrawal even when profile access has ended. Do not render the candidate in that case.
        $records = SkillEndorsement::forEmployer($request->user())->whereIn('status', ['pending', 'endorsed'])
            ->with(['disputes' => fn ($q) => $q->where('requester_id', $request->user()->id)->select('id', 'skill_endorsement_id')])
            ->when($request->has('endorsement'), fn ($q) => $q->whereKey($request->integer('endorsement')))
            ->where(fn ($q) => $q->where('status', 'endorsed')->orWhere(fn ($pending) => $pending->available()))
            ->with(['contact.company:id,name', 'contact.profile:id,display_name,handle,skills,specialties,career_stage,practical_skills'])
            ->withExists(['contact as available' => fn ($contact) => $contact->professionalConnection()])
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->paginate(12);

        return view('endorsements.employer', compact('records'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['contact' => 'required|integer|min:1', 'skill' => 'required|string|max:80']);
        DB::transaction(function () use ($request, $data) {
            // Serialize across all companies owned by the same reviewer, including profile edits and blocks.
            $profile = $this->ownProfile($request);
            $contact = $profile->contactRequests()->professionalConnection()->lockForUpdate()->findOrFail($data['contact']);
            $key = SkillEndorsement::keyFor($data['skill']);
            if (! isset(SkillEndorsement::skills($profile)[$key])) {
                throw ValidationException::withMessages(['skill' => 'Choose a skill currently listed on your profile.']);
            }

            $prior = SkillEndorsement::forProfile($profile)->whereHas('contact', fn ($q) => $q->where('sender_id', $contact->sender_id));
            if ((clone $prior)->where('skill_key', $key)->where(fn ($q) => $q->whereIn('status', ['pending', 'endorsed'])
                ->orWhere('updated_at', '>', now()->subDays(config('recruiting.cooldown_days'))))->exists()) {
                throw ValidationException::withMessages(['skill' => 'You already requested this skill from this employer. Closed requests have a '.config('recruiting.cooldown_days').'-day waiting period.']);
            }
            if ($prior->where('created_at', '>', now()->subWeek())->count() >= 3) {
                throw ValidationException::withMessages(['contact' => 'You can request up to three endorsements from this employer in seven days.']);
            }

            $record = new SkillEndorsement;
            $record->contact()->associate($contact);
            $record->skill_key = $key;
            $record->saveOrFail();
            NoticeCenter::send($contact->sender, NoticeTopic::Endorsements, 'Skill endorsement requested',
                'A candidate you’re connected with asked you to review a skill.', 'employer.endorsements.index',
                ['endorsement' => $record->id], 'request-'.$record->id, ['id' => $record->id, 'status' => 'pending']);
        });

        return to_route('candidate.endorsements.index')->with('notice', 'Endorsement requested.');
    }

    private function ownProfile(Request $request): CandidateProfile
    {
        return CandidateProfile::where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
    }

    public function manage(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:cancel,share',
            'visibility' => ['required_if:action,share', Rule::in(array_keys(SkillEndorsement::AUDIENCES))],
            'previous' => ['required_if:action,share', Rule::in(array_keys(SkillEndorsement::AUDIENCES))],
        ]);
        DB::transaction(function () use ($request, $id, $data) {
            $profile = $this->ownProfile($request);
            $cancel = $data['action'] === 'cancel';
            $query = SkillEndorsement::forProfile($profile);
            if (! $cancel && $data['visibility'] !== 'private') {
                (clone $query)->findOrFail($id)->contact()->professionalConnection()->lockForUpdate()->firstOrFail();
            }
            $record = $query->lockForUpdate()->findOrFail($id);
            if ($record->status !== ($cancel ? 'pending' : 'endorsed') || (! $cancel && $record->visibility !== $data['previous'])) {
                throw ValidationException::withMessages(['action' => 'This request changed. Refresh before trying again.']);
            }
            if ($cancel) {
                $record->status = 'cancelled';
            } else {
                if ($data['visibility'] !== 'private') {
                    abort_unless(isset(SkillEndorsement::skills($profile)[$record->skill_key]), 404);
                }
                $record->visibility = $data['visibility'];
            }
            $record->saveOrFail();
        });

        return to_route('candidate.endorsements.index')->with('notice', $data['action'] === 'cancel' ? 'Request cancelled.' : 'Endorsement visibility updated.');
    }

    public function respond(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:endorse,decline,withdraw',
            'basis' => ['required_if:action,endorse', Rule::in(array_keys(SkillEndorsement::BASES))],
            'confirm' => 'accepted_if:action,endorse',
        ]);
        $status = match ($data['action']) {
            'endorse' => 'endorsed', 'decline' => 'declined', 'withdraw' => 'withdrawn',
        };
        DB::transaction(function () use ($id, $request, $data, $status) {
            $user = $request->user();
            $contact = SkillEndorsement::forEmployer($user)->findOrFail($id)->contact;
            $profile = CandidateProfile::lockForUpdate()->findOrFail($contact->candidate_profile_id);
            $withdraw = $status === 'withdrawn';
            $available = ContactRequest::professionalConnection()->where('sender_id', $user->id)->whereKey($contact->id)->lockForUpdate()->first();
            abort_unless($withdraw || $available, 404);
            $record = SkillEndorsement::forEmployer($user)->lockForUpdate()->findOrFail($id);
            if ($record->status !== ($withdraw ? 'endorsed' : 'pending')) {
                throw ValidationException::withMessages(['action' => 'This request is no longer open.']);
            }
            if (! $withdraw) {
                abort_unless(isset(SkillEndorsement::skills($profile)[$record->skill_key]), 404);
            }
            $record->status = $status;
            $record->basis = $status === 'endorsed' ? $data['basis'] : null;
            $record->visibility = 'private';
            $record->responded_at = now();
            $record->saveOrFail();
            if ($available) {
                NoticeCenter::send($profile->user, NoticeTopic::Endorsements, 'Skill endorsement update',
                    $status === 'endorsed' ? 'An employer endorsed your skill. Choose who can see it.' : 'An endorsement was '.$status.'.',
                    'candidate.endorsements.index', ['endorsement' => $record->id], $status.'-'.$record->id, ['id' => $record->id, 'status' => $status]);
            }
        });

        return to_route('employer.endorsements.index')->with('notice', $status === 'endorsed' ? 'Skill endorsed.' : 'Endorsement '.$status.'.');
    }
}
