<?php

namespace App\Services;

use App\Enums\Workplace;
use App\Models\ApplicationSubmission;
use App\Models\ContactRequest;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OfferLetters
{
    public const TEMPLATES = [
        'standard' => ['Standard', 'We are pleased to offer you the following position. Please review the details below and respond by the date shown.'],
        'welcome' => ['Team welcome', 'We enjoyed getting to know you and would love to have you on our team. Here is what we can offer you.'],
        'service' => ['Service department', 'We would like you to join our service team. We look forward to the expertise you will bring to our shop and our customers.'],
    ];

    public const PAY = [
        'hourly' => 'per hour', 'annual' => 'per year', 'flat_rate' => 'per flat-rate hour',
        'base_plus_commission' => 'annual base plus commission', 'commission' => 'Commission only',
    ];

    // Resolve the recipient from an existing relationship. Never take a recipient or company from the form.
    public static function target(User $owner, string $source, int $entry): JobOffer
    {
        if ($source === 'revision') {
            $previous = JobOffer::visibleTo($owner)->where('owner_id', $owner->id)->lockForUpdate()->findOrFail($entry);
            if (! $previous->canRevise()) {
                throw ValidationException::withMessages(['offer' => 'This offer is no longer open for revisions.'])
                    ->redirectTo(route('offers.show', $previous));
            }
            $offer = $previous->replicate(['terms', 'expires_at', 'status', 'resolved_at', 'superseded_at']);
            $offer->status = 'pending';
            $offer->revision = $previous->revision + 1;
            $offer->setRelation('previous', $previous);
        } else {
            $offer = new JobOffer;
            $offer->owner_id = $owner->id;
            if ($source === 'pipeline') {
                $card = PipelineEntry::accessibleTo($owner)->whereNotIn('stage', PipelineEntry::CLOSED)
                    ->lockForUpdate()->findOrFail($entry);
                if (! $card->application_submission_id) {
                    $contact = ContactRequest::conversationsFor($owner)->where('sender_id', $owner->id)
                        ->where('employer_id', $card->employer_id)->where('candidate_profile_id', $card->candidate_profile_id)
                        ->latest('id')->lockForUpdate()->firstOrFail();
                    $offer->contact_request_id = $contact->id;
                    $offer->candidate_id = $contact->profile->user_id;
                    $offer->job_listing_id = $card->job_listing_id;
                } else {
                    $entry = $card->application_submission_id;
                }
            }
            if (! $offer->contact_request_id) {
                $application = ApplicationSubmission::receivedBy($owner)->contactable()->whereNull('rejected_at')
                    ->lockForUpdate()->findOrFail($entry);
                $offer->application_submission_id = $application->id;
                $offer->candidate_id = $application->user_id;
                $offer->job_listing_id = $application->job_listing_id;
            }
            $offer->employer_id = $offer->listing->employer_id;
            $offer->setRelation('previous', null);
        }

        abort_if($offer->candidate_id === $owner->id, 404);
        if ($offer->contact_request_id) {
            $candidate = User::activePortalMember('candidate', 'candidate.dashboard.view', 'applications.own.view')->findOrFail($offer->candidate_id);
            abort_if($owner->messagingPauseUntil() || $candidate->messagingPauseUntil(), 403);
        }
        if ($source === 'pipeline' && $offer->contact_request_id) {
            abort_if($offer->hasClosedApplication(), 404);
        }

        return $offer;
    }

    public static function identity(JobOffer $offer, User $owner): array
    {
        $job = $offer->listing;

        return [
            'candidate' => $offer->submission?->applicant['name'] ?? $offer->contact->profile->display_name,
            'company' => $job->employer->name, 'logo' => $job->employer->logoUrl(),
            'title' => $offer->submission?->job_title ?? $job->title, 'signer' => $owner->name,
            'confidential' => $job->is_confidential || $offer->submission?->company_name === 'Confidential',
        ];
    }

    public static function defaults(JobOffer $offer): array
    {
        if ($offer->previous) {
            return $offer->previous->terms['fields'];
        }

        $job = $offer->listing;

        return [
            'template' => 'standard', 'basis' => $job->pay_basis?->value ?? 'hourly',
            'location' => $job->workplace === Workplace::Remote ? 'Remote' : $job->city.', '.$job->state_code,
            'schedule' => $job->employmentType->name, 'benefits' => $job->benefits ?: $job->employer->benefits,
            'zone' => 'America/New_York', 'deadline' => now('America/New_York')->addWeek()->toDateString(),
        ];
    }

    public static function validate(Request $request): array
    {
        $fields = $request->validate([
            'template' => ['required', Rule::in(array_keys(self::TEMPLATES))],
            'basis' => ['required', Rule::in(array_keys(self::PAY))],
            'amount' => ['required_unless:basis,commission', 'prohibited_if:basis,commission', 'nullable', 'numeric', 'min:0.01', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'pay_details' => 'required_if:basis,commission,base_plus_commission|nullable|string|max:1500',
            'schedule' => 'required|string|max:250',
            'location' => 'required|string|max:250',
            'benefits' => 'nullable|string|max:3000',
            'message' => 'nullable|string|max:3000',
            'start' => 'required|date_format:Y-m-d|after:deadline',
            'deadline' => 'required|date_format:Y-m-d',
            'zone' => ['required', Rule::in(array_keys(InterviewTimes::zones()))],
        ], ['start.after' => 'The start date must be after the response deadline.']);

        foreach ($fields as $key => $value) {
            if ($value !== null) {
                $fields[$key] = str_replace(["\r\n", "\r"], "\n", (string) $value);
            }
        }
        if (self::expiration($fields)->lte(now())) {
            throw ValidationException::withMessages(['deadline' => 'Choose today or a future response deadline in the selected time zone.']);
        }

        return $fields;
    }

    public static function expiration(array $fields): CarbonImmutable
    {
        return CarbonImmutable::parse($fields['deadline'], $fields['zone'])->addDay()->startOfDay()->utc();
    }

    public static function preview(JobOffer $offer, array $identity, array $fields): string
    {
        $offer->expires_at = self::expiration($fields);
        $offer->terms = $identity + [
            'fields' => $fields,
            'intro' => self::TEMPLATES[$fields['template']][1],
            'pay' => ($fields['basis'] === 'commission' ? '' : '$'.number_format((float) $fields['amount'], 2).' ').self::PAY[$fields['basis']],
        ];

        // Bind confirmation to the exact preview, participants and prior state, including a concurrent withdrawal.
        return hash_hmac('sha256', json_encode([
            $offer->owner_id, $offer->candidate_id, $offer->job_listing_id, $offer->employer_id,
            $offer->application_submission_id, $offer->contact_request_id, $offer->revision,
            $offer->previous?->id, $offer->previous?->status, $offer->terms,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
