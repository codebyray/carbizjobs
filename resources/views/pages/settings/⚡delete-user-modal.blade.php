<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use App\Models\PlanBilling;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        DB::transaction(function () use ($logout) {
            // Serialize administrator departures with staff assignment changes.
            Role::where('guard_name', 'web')->where('name', 'admin')->lockForUpdate()->first();
            $user = User::lockForUpdate()->findOrFail(Auth::id());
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
                {{ __('This permanently removes your account, profiles, resumes and owned job listings. Support requests and attachments, reported messages, billing records and audit history may remain. Enter your password to confirm.') }}
            </flux:subheading>
        </div>

        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled" class="solid-secondary">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </div>
    </form>
</flux:modal>
