<?php

namespace App\Models;

use App\Enums\NoticeTopic;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cookie;

final class PushDevice extends Model
{
    use HasUuids;

    public const COOKIE = 'portal_push_device';

    protected $hidden = ['subscription', 'endpoint_hash', 'activity_id'];

    protected function casts(): array
    {
        return ['subscription' => 'encrypted:array', 'topics' => 'array', 'last_sent_at' => 'datetime', 'version' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function eligible(User $user): bool
    {
        return $user->hasVerifiedEmail() && ! $user->can('admin.access')
            && ($user->can('candidate-portal') || $user->can('employer-portal'));
    }

    public static function configured(): bool
    {
        return config('fortify.domain') && filled(config('services.push.publicKey'))
            && filled(config('services.push.privateKey')) && filled(config('services.push.subject'));
    }

    /** @return array<string, string> */
    public static function choices(User $user): array
    {
        $topics = [
            NoticeTopic::Messages, NoticeTopic::References, NoticeTopic::Endorsements, NoticeTopic::Matches, NoticeTopic::Following,
            NoticeTopic::ApplicationUpdates, NoticeTopic::ApplicantActivity,
            NoticeTopic::HiringEvents, NoticeTopic::EventInvitations, NoticeTopic::EventReminders,
            NoticeTopic::Interviews, NoticeTopic::InterviewDay, NoticeTopic::InterviewHour,
            NoticeTopic::InterviewResponse, NoticeTopic::InterviewFollowUp, NoticeTopic::Offers, NoticeTopic::HireReminder, NoticeTopic::Inquiries,
            NoticeTopic::JobInvitations, NoticeTopic::InvitationResponses, NoticeTopic::InquiryResponses, NoticeTopic::CandidateMatches, NoticeTopic::Listings, NoticeTopic::Expiration,
            NoticeTopic::ApplicantReminder, NoticeTopic::RecruitingEscalation,
            NoticeTopic::RecruitingFollowUp, NoticeTopic::FollowUp, NoticeTopic::Support,
            NoticeTopic::Certifications, NoticeTopic::CertificationDecision,
        ];

        $choices = [];
        foreach ($topics as $topic) {
            if ($topic->allowed($user) && $topic->enabled($user, 'inbox')) {
                $choices[$topic->value] = $topic->label();
            }
        }

        return $choices;
    }

    public static function acceptsEndpoint(string $url): bool
    {
        // Only browser push services, always HTTPS and never a custom port or credentials.
        return (bool) preg_match('~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|[a-z0-9-]+\.notify\.windows\.com)/[a-zA-Z0-9._:/?=&%+,-]+\z~D', $url);
    }

    // A persistent encrypted cookie identifies this browser across ordinary session expiry.
    public static function signedIn(User $user): void
    {
        if (! ($id = request()->cookie(self::COOKIE))) {
            return;
        }

        $device = self::find($id);
        if ($device && $device->user_id === $user->id && $device->version === (int) $user->moderation_version && self::eligible($user)) {
            $device->activity_id = session('security_session');
            $device->save();

            return;
        }

        $device?->delete();
        Cookie::queue(Cookie::forget(self::COOKIE));
    }
}
