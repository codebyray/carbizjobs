<?php

namespace App\Services;

use App\Models\EarlyAccessInvitation;
use App\Models\EmployerProspect;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\EarlyAccessInvite;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

final class InvitationDelivery
{
    public static function issue(User $actor, EarlyAccessInvitation $invitation, int $days, int $limit = 1, bool $founding = false): string
    {
        if (PlatformSetting::registrationMode($invitation->role) === 'paused') {
            throw ValidationException::withMessages(['role' => 'Registration is paused for this account type.']);
        }
        if ($invitation->email && User::where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already has an account.']);
        }

        $token = $invitation->issue($days, $limit);
        if ($invitation->email) {
            if ($invitation->role === 'employer') {
                $prospect = EmployerProspect::where('email', $invitation->email)->lockForUpdate()->first();
                if ($prospect) {
                    $prospect->recordContact();
                    $prospect->log($actor, $founding ? 'founding' : 'invite');
                }
            }
            Notification::route('mail', $invitation->email)->notify(new EarlyAccessInvite($invitation, $token, $founding));
        }

        return $token;
    }
}
