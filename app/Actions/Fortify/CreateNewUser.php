<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Jobs\SubscribeToNewsletter;
use App\Models\EarlyAccessInvitation;
use App\Models\EmployerProspect;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\MarketingAttribution;
use App\Services\Newsletter;
use App\Services\ReferralProgram;
use App\Services\SocialRegistration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $access = Validator::make($input, [
            'role' => ['required', 'string', 'in:employer,candidate'],
            'invitation' => ['sometimes', 'integer', 'min:1'],
            'newsletter' => ['sometimes', 'boolean'],
        ])->validate();

        $user = DB::transaction(function () use ($access, $input): User {
            if (array_key_exists('social_nonce', $input)) {
                PlatformSetting::lockForConnections();
            }
            // Check access before the unique email rule can disclose account membership.
            $email = is_string($input['email'] ?? null) ? Str::lower($input['email']) : '';
            $invitation = EarlyAccessInvitation::forRegistration(
                $access['role'], $email, session(EarlyAccessInvitation::SESSION),
                isset($access['invitation']) ? (int) $access['invitation'] : null,
            );
            $passwordless = array_key_exists('social_nonce', $input)
                && blank($input['password'] ?? null) && blank($input['password_confirmation'] ?? null);
            $validated = Validator::make(['email' => $email] + $input, [
                ...$this->profileRules(),
                'password' => $passwordless ? ['nullable', 'string'] : $this->passwordRules(),
            ])->validate();

            $user = new User([
                'name' => $validated['name'],
                'email' => $email,
                'password' => $passwordless ? null : $validated['password'],
            ]);

            $user->onboarding_started_at = now();
            $user->saveOrFail();
            $user->assignRole($access['role']);
            if (array_key_exists('social_nonce', $input)) {
                SocialRegistration::attach($user, $input['social_nonce']);
            }
            $invitation?->redeem();
            if ($access['role'] === 'employer') {
                EmployerProspect::registered($user);
            }
            MarketingAttribution::registered($user, $access['role'], $invitation);
            if (empty($input['skip_referral'])) {
                ReferralProgram::registered($user, $access['role'], $invitation);
            }

            // A group link or open signup may supersede a waitlist request for either role.
            EarlyAccessInvitation::where('email', $email)->whereIn('status', ['pending', 'invited'])
                ->update(['status' => 'closed', 'token_hash' => null]);

            return $user;
        }, 3);
        session()->forget(['social.signup', EarlyAccessInvitation::SESSION, ReferralProgram::SESSION, MarketingAttribution::SESSION]);

        if (($access['newsletter'] ?? false) && Newsletter::configured()) {
            try {
                SubscribeToNewsletter::dispatch($user->id, $user->email, config('services.emailoctopus.list_id'))->afterCommit();
            } catch (\Throwable) {
                // An unavailable queue must not prevent a completed registration from signing in.
                logger()->warning('Newsletter signup could not be queued after registration.');
            }
        }

        return $user;
    }
}
