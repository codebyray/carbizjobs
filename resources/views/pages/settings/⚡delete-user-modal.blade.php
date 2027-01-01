<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use App\Models\PlanBilling;
use App\Models\User;
use App\Services\AccountSecurity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    public function confirmEmail(): void
    {
        session()->put('url.intended', route('profile.edit'));
        $this->redirectRoute('password.confirm');
    }

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        AccountSecurity::requireEmailConfirmation(Auth::user());
        $this->validate([
            'password' => Auth::user()->hasPassword() ? $this->currentPasswordRules() : ['required', 'in:DELETE'],
        ]);

        DB::transaction(function () use ($logout) {
            // Serialize administrator departures with staff assignment changes.
            Role::where('guard_name', 'web')->where('name', 'admin')->lockForUpdate()->first();
            $user = User::lockForUpdate()->findOrFail(Auth::id());
            abort_unless($user->password === Auth::user()->password, 403);
            AccountSecurity::requireEmailConfirmation($user);
            if ($user->hasRole('admin') && ! User::activePortalMember('admin', 'admin.access')
                ->whereKeyNot($user->id)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['password' => 'Assign another active, verified administrator before deleting your account.']);
            }

            if (PlanBilling::where('user_id', $user->id)->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['password' => 'Close pending checkouts and end company subscriptions in Plan and usage before deleting your account.']);
            }

            $logout();
            $user->delete();
        });

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

            <flux:subheading>
                {{ __('This permanently removes your account, profiles, resumes and owned job listings. Support requests and attachments, reported messages, billing records and audit history may remain.') }}
            </flux:subheading>
        </div>

        @if (auth()->user()->hasPassword())
            <flux:input wire:model="password" label="Confirm with your password" type="password" viewable />
        @elseif (\App\Services\AccountSecurity::emailConfirmed(auth()->user()))
            <flux:input wire:model="password" label="Type DELETE to confirm" autocomplete="off" />
        @else
            <flux:button type="button" variant="primary" wire:click="confirmEmail">Confirm your email first</flux:button>
        @endif

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled" class="solid-secondary">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            @if (auth()->user()->hasPassword() || \App\Services\AccountSecurity::emailConfirmed(auth()->user()))
                <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                    {{ __('Delete account') }}
                </flux:button>
            @endif
        </div>
    </form>
</flux:modal>
