<?php

namespace App\Actions;

use App\Enums\EmployerStatus;
use App\Enums\HiringStage;
use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\JobInvitation;
use App\Models\JobInvitationTemplate;
use App\Models\PipelineEntry;
use App\Models\RecruiterProfile;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Services\PipelineProgress;
use App\Services\SourcingAttribution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class InviteCandidate
{
    public function send(User $sender, int $profileId, array $data): JobInvitation
    {
        return DB::transaction(function () use ($sender, $profileId, $data) {
            $owner = User::lockForUpdate()->findOrFail($sender->id);
            abort_unless($owner->hasVerifiedEmail() && $owner->can(['employer-portal', ...JobInvitation::PERMISSIONS]), 403);
            $company = $owner->employers()->where('status', EmployerStatus::Active)->lockForUpdate()->findOrFail($data['employer_id']);
            $profile = JobInvitation::prospects($owner)->lockForUpdate()->find($profileId);
            if (! $profile) {
                throw ValidationException::withMessages(['candidate' => 'This candidate is unavailable for an invitation. Check for a pending request.']);
            }
            $job = JobInvitation::openings($owner, $profile)->where('employer_id', $company->id)
                ->lockForUpdate()->find($data['job_listing_id']);
            if (! $job) {
                throw ValidationException::withMessages(['job_listing_id' => 'Choose an open, non-confidential job without a prior invitation or application.']);
            }
            $job->setRelation('employer', $company);
            $message = JobInvitationTemplate::personalize($data['message'], $profile, $job);
            Validator::make(['message' => $message], ['message' => ContactCandidate::MESSAGE_RULES], [
                'message.not_regex' => 'Leave out links, phone numbers and email addresses.',
            ])->validate();

            ContactCandidate::reserve($owner, $company);
            $invite = new JobInvitation;
            $invite->sender_id = $owner->id;
            $invite->employer_id = $company->id;
            $invite->recruiter_profile_id = RecruiterProfile::selectedId($company, $profile->user_id, $data['recruiter_profile_id'] ?? null);
            $invite->candidate_profile_id = $profile->id;
            $invite->job_listing_id = $job->id;
            $invite->listing_published_at = $job->published_at;
            $invite->valid_until = now()->addDays(JobInvitation::VALID_DAYS)->min($job->expires_at);
            $origin = SourcingAttribution::engage($data['origin'] ?? null, $owner, $profile->id, 'invited', $company, $job->id);
            $invite->sourcing_channel = $origin['channel'] ?? null;
            $invite->talent_pool_id = $origin['pool'] ?? null;
            $invite->message = $message;
            $invite->saveOrFail();

            if ($data['pipeline'] ?? false) {
                $card = self::card($invite)->first();
                if (! $card) {
                    $card = new PipelineEntry;
                    $card->user_id = $owner->id;
                    $card->employer_id = $company->id;
                    $card->candidate_profile_id = $profile->id;
                    $card->job_listing_id = $job->id;
                    $card->stage = HiringStage::Contacted;
                    $card->auto_advance = true;
                    $card->saveOrFail();
                    $card->record($card->stage, actor: $owner->id);
                }
            }
            PipelineProgress::invitation($invite, HiringStage::Contacted);
            NoticeCenter::send($profile->user, NoticeTopic::JobInvitations, 'You’re invited to apply',
                'An employer invited you to consider a job. Review the invitation and decide whether to apply.',
                'candidate.invitations.index', ['invitation' => $invite->id], 'job-invite-'.$invite->id);

            return $invite;
        }, 3);
    }

    public function respond(User $recipient, int $id, string $action): void
    {
        DB::transaction(function () use ($recipient, $id, $action) {
            $profile = CandidateProfile::where('user_id', $recipient->id)->lockForUpdate()->firstOrFail();
            $invite = $profile->jobInvitations()->where('status', 'pending')->actionable()->lockForUpdate()->findOrFail($id);
            $accepted = $action === 'accept';
            $invite->status = $accepted ? 'accepted' : 'declined';
            $invite->responded_at = now();
            $invite->saveOrFail();
            if ($accepted) {
                PipelineProgress::invitation($invite, HiringStage::Interested);
            }
            NoticeCenter::send($invite->sender, NoticeTopic::InvitationResponses, 'Job invitation '.$invite->status,
                $accepted ? 'A candidate expressed interest. An application is a separate step.' : 'A candidate declined your invitation.',
                'employer.invitations.index', ['invitation' => $id], 'job-invite-response-'.$id, ['status' => $invite->status]);
        }, 3);
    }

    // The listing is locked by Quick Apply. A direct application is not an explicit acceptance.
    public static function applied(ApplicationSubmission $submission, User $candidate): void
    {
        $invite = JobInvitation::receivedBy($candidate)->where('sender_id', $submission->owner_id)
            ->where('job_listing_id', $submission->job_listing_id)->actionable()->lockForUpdate()->first();
        if (! $invite) {
            return;
        }
        $invite->application_submission_id = $submission->id;
        $invite->saveOrFail();
        $card = self::card($invite)->whereNull('application_submission_id')->first();
        if ($card && ! in_array($card->stage, PipelineEntry::CLOSED, true)) {
            $card->application_submission_id = $submission->id;
            $card->revision++;
            $card->saveOrFail();
            PipelineProgress::interested($submission);
        }
    }

    private static function card(JobInvitation $invite): Builder
    {
        return PipelineEntry::where('user_id', $invite->sender_id)->where('employer_id', $invite->employer_id)
            ->where('job_listing_id', $invite->job_listing_id)->where('candidate_profile_id', $invite->candidate_profile_id)
            ->lockForUpdate();
    }
}
