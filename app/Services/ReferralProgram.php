<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Models\EarlyAccessInvitation;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\Referral;
use App\Models\ReferralLink;
use App\Models\User;
use Illuminate\Support\Str;

final class ReferralProgram
{
    public const SESSION = 'referral_visits';

    public static function visit(ReferralLink $link): void
    {
        if (! self::sessionLink($link->role)) {
            session()->put(self::SESSION.'.'.$link->role, [
                'id' => $link->id, 'until' => now()->addDays(7)->timestamp,
            ]);
            $link->increment('visits');
        }
    }

    public static function sessionLink(string $role): ?ReferralLink
    {
        $visit = session(self::SESSION.'.'.$role);
        if (! $visit || $visit['until'] <= now()->timestamp || ! PlatformSetting::option('referrals')) {
            return null;
        }

        $link = ReferralLink::where('role', $role)->find($visit['id']);

        return $link?->eligible() ? $link : null;
    }

    // Called inside Fortify's registration transaction. An email-bound waitlist
    // request can carry its attribution across devices, never an invitation grant.
    public static function registered(User $user, string $role, ?EarlyAccessInvitation $invitation): void
    {
        if (! PlatformSetting::option('referrals')) {
            return;
        }

        $link = $invitation?->email && $invitation->referral_link_id
            ? ReferralLink::where('role', $role)->find($invitation->referral_link_id)
            : self::sessionLink($role);

        if (! $link || $link->user_id === $user->id || ! $link->eligible()) {
            return;
        }

        $referral = new Referral;
        $referral->user_id = $user->id;
        $referral->status = $role === 'candidate' ? 'registered' : 'pending';
        if (self::sameMailbox($user, $link->owner)) {
            $referral->status = 'blocked';
            $referral->reason = 'Matching mailbox';
        }
        $link->referrals()->save($referral);
    }

    // Both review paths run inside a publication transaction. Lock the link
    // before reading the cap so simultaneous publications share one allowance.
    public static function published(Employer $company, JobListing $job): void
    {
        if ($job->status !== ListingStatus::Published || ! $job->wasChanged('first_published_at')
            || $job->isSample() || $company->status !== EmployerStatus::Active) {
            return;
        }
        $pending = Referral::where('user_id', $company->user_id)->where('status', 'pending');
        $linkId = (clone $pending)->value('referral_link_id');
        if (! $linkId) {
            return;
        }

        $link = ReferralLink::lockForUpdate()->find($linkId);
        $referral = $pending->lockForUpdate()->first();
        if (! $link || ! $referral) {
            return;
        }

        $now = now('UTC');
        $referral->employer_id = $company->id;
        $referral->qualified_at = $now;
        $reason = self::ineligibleReason($link, $company);
        if ($reason) {
            $referral->status = 'blocked';
            $referral->reason = $reason;
        } elseif ($link->referrals()->where('status', 'rewarded')->where('qualified_at', '>=', $now->copy()->startOfMonth())
            ->lockForUpdate()->pluck('id')->count() >= PlatformSetting::option('referral_limit')) {
            $referral->status = 'capped';
        } else {
            $referral->status = 'rewarded';
            $referral->reward_type = PlatformSetting::option('referral_type');
            $referral->expires_at = $now->copy()->addDays(PlatformSetting::option('referral_days'));
        }
        $referral->saveOrFail();

        if ($referral->status === 'rewarded') {
            NoticeCenter::send($link->owner, NoticeTopic::Upgrades, 'Referral credit earned',
                $link->company->name.' earned a '.$referral->reward_type->label().' credit. Use it by '.$referral->expires_at->format('M j, Y · H:i').' UTC.',
                'referrals.index', [], 'referral-reward-'.$referral->id, ['referral' => $referral->id]);
        }
    }

    private static function ineligibleReason(ReferralLink $link, Employer $company): ?string
    {
        if ($link->role !== 'employer' || ! $link->eligible() || ! $company->user?->hasVerifiedEmail()
            || ! $company->user->can('employer-portal') || $company->user->can('admin.access')) {
            return 'Owner or company no longer eligible';
        }
        if ($company->user_id === $link->user_id || self::sameMailbox($company->user, $link->owner)) {
            return 'Matching owner or mailbox';
        }
        $phone = fn ($value) => substr(preg_replace('/\D/', '', (string) $value), -10);
        if (strlen($phone($company->phone)) === 10 && $phone($company->phone) === $phone($link->company->phone)) {
            return 'Matching business phone';
        }
        if (Str::slug($company->name) === Str::slug($link->company->name)
            && $company->zip_code === $link->company->zip_code) {
            return 'Matching business name and ZIP';
        }

        return null;
    }

    private static function sameMailbox(User $first, User $second): bool
    {
        $normalize = function ($email) {
            [$local, $domain] = array_pad(explode('@', Str::lower($email), 2), 2, '');
            $local = Str::before($local, '+');

            return in_array($domain, ['gmail.com', 'googlemail.com'], true)
                ? str_replace('.', '', $local).'@gmail.com' : $local.'@'.$domain;
        };

        return $normalize($first->email) === $normalize($second->email);
    }
}
