<?php

namespace App\Services;

use App\Enums\ApplicationTemplate;
use App\Events\PortalChanged;
use App\Models\ApplicationSubmission;
use App\Models\JobOffer;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApplicationMessenger
{
    public function recipients(User $owner, array $ids, bool $lock = false): Collection
    {
        $entries = ApplicationSubmission::receivedBy($owner)->contactable()
            ->whereNull('rejected_at')->whereNull('hired_at')->whereKey($ids)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->with(['latestCommunication', 'latestInterview', 'candidate'])->get();

        if ($entries->count() !== count($ids)) {
            $this->changed();
        }

        foreach ($entries as $entry) {
            if ($entry->latestInterview?->active_until->isFuture()
                || JobOffer::forApplication($entry)->undecidedOrAccepted()->when($lock, fn ($q) => $q->lockForUpdate())->exists()) {
                $this->changed();
            }
        }

        return $entries;
    }

    public function choices(Collection $entries): array
    {
        $choices = ApplicationTemplate::cases();
        foreach ($entries as $entry) {
            if ($entry->latestCommunication?->awaitingAnswer()) {
                return [ApplicationTemplate::Rejection];
            }
            if ($entry->invited_at) {
                if (! $entry->latestInterview?->canRecord()) {
                    return [ApplicationTemplate::Rejection];
                }
                $choices = [ApplicationTemplate::Consideration, ApplicationTemplate::Rejection];
            }
        }

        return $choices;
    }

    public function preview(User $owner, Collection $entries, ApplicationTemplate $kind, string $body, ?string $nextSteps = null, ?string $expected = null): array
    {
        if (! in_array($kind, $this->choices($entries), true)) {
            $this->changed();
        }

        $messages = [];
        foreach ($entries as $entry) {
            $messages[$entry->id] = strtr($body, [
                '{name}' => $entry->applicant['name'], '{job}' => $entry->job_title, '{company}' => $entry->company_name,
            ]);
            if (mb_strlen($messages[$entry->id]) > 2000) {
                throw ValidationException::withMessages(['communication_body' => 'A personalized message exceeds 2,000 characters. Shorten the text or use fewer placeholders.'])
                    ->redirectTo(route('employer.applicants.compose', ['applications' => $entries->modelKeys()]));
            }
        }

        // Bind the exact rendered text to this owner and the state of every recipient.
        $preview = Crypt::encryptString(json_encode([
            'purpose' => 'quick-apply', 'owner' => $owner->id, 'expires' => now()->addMinutes(15)->timestamp,
            'next_steps' => $nextSteps, 'expected_response_on' => $expected,
            'kind' => $kind->value, 'versions' => $this->versions($entries), 'messages' => $messages,
        ], JSON_THROW_ON_ERROR));

        return compact('messages', 'preview');
    }

    public function send(User $owner, string $token): array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            $this->changed();
        }
        if (($data['purpose'] ?? null) !== 'quick-apply' || $data['owner'] !== $owner->id || $data['expires'] <= now()->timestamp) {
            $this->changed();
        }

        if (isset($data['expected_response_on']) && $data['expected_response_on'] < now('America/New_York')->toDateString()) {
            $this->changed();
        }

        $ids = array_keys($data['messages']);
        DB::transaction(function () use ($owner, $data, $ids) {
            $entries = $this->recipients($owner, $ids, true);
            $kind = ApplicationTemplate::from($data['kind']);
            if ($data['versions'] !== $this->versions($entries) || ! in_array($kind, $this->choices($entries), true)) {
                $this->changed();
            }

            foreach ($entries as $entry) {
                $entry->reviewed_at ??= now();
                if ($kind === ApplicationTemplate::Rejection) {
                    $entry->rejected_at = now();
                } elseif (in_array($kind, [ApplicationTemplate::Phone, ApplicationTemplate::Video, ApplicationTemplate::InPerson], true)) {
                    $entry->invitation = $kind;
                    $entry->invited_at = now();
                }
                $entry->saveOrFail();
                if ($kind !== ApplicationTemplate::Rejection) {
                    PipelineProgress::contacted($entry);
                }
                $message = $entry->communications()->forceCreate([
                    'kind' => $kind, 'body' => $data['messages'][$entry->id],
                    'next_steps' => $data['next_steps'] ?? null, 'expected_response_on' => $data['expected_response_on'] ?? null,
                ]);
                ApplicationNotices::communication($entry, $message);
            }
            PortalChanged::notify($owner);
        }, 3);

        return $ids;
    }

    private function versions(Collection $entries): array
    {
        return $entries->map(fn ($entry) => [
            $entry->id, $entry->user_id, $entry->job_listing_id, $entry->status(),
            $entry->latestCommunication?->id, $entry->latestCommunication?->answered_at?->timestamp,
            $entry->latestInterview?->id, $entry->latestInterview?->revision,
        ])->all();
    }

    private function changed(): never
    {
        throw ValidationException::withMessages(['applications' => 'The preview expired or a selection changed. No messages were sent. Review the applications again.'])
            ->redirectTo(route('employer.applicants.index'));
    }
}
