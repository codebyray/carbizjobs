<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Services\AccountSecurity;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
            'disconnect_providers' => ['sometimes', 'boolean'],
        ])->validate();

        AccountSecurity::changePassword($user, $input['password'], keepCurrent: false, disconnectProviders: (bool) ($input['disconnect_providers'] ?? false));
    }
}
