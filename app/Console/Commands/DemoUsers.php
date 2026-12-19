<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class DemoUsers extends Command
{
    protected $signature = 'users:demo {--remove : Remove the local test logins after removing sample jobs}';

    protected $description = 'Create verified test accounts with random local passwords';

    private const ACCOUNTS = [
        'admin' => ['Taylor Admin', 'admin@carbizjobs.invalid'],
        'candidate' => ['Casey Candidate', 'candidate@carbizjobs.invalid'],
        'employer' => ['Jamie Employer', DemoJobs::OWNER],
    ];

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Test logins are only available locally and in tests.');

            return self::FAILURE;
        }

        $file = storage_path(app()->environment('testing') ? 'framework/testing/demo-logins.txt' : 'app/private/demo-logins.txt');
        if ($this->option('remove')) {
            DB::transaction(function (): void {
                foreach (self::ACCOUNTS as [$name, $email]) {
                    $account = User::whereEmail($email)->where('name', $name)->first();
                    if ($account?->employers()->withTrashed()->exists() || $account?->jobOrders()->exists()) {
                        throw new RuntimeException('Remove demo listings first with php artisan jobs:demo --remove.');
                    }
                    $account?->delete();
                }
            });
            File::delete($file);

            return self::SUCCESS;
        }

        if (file_exists($file)) {
            $this->warn('Existing credentials were left intact at '.$file);

            return self::SUCCESS;
        }

        $credentials = [route('login')];
        DB::transaction(function () use (&$credentials, $file): void {
            foreach (self::ACCOUNTS as $role => [$name, $email]) {
                $user = User::firstOrNew(['email' => $email]);
                if ($user->exists && ! ($role === 'employer' && $user->name === 'Local preview' && ! $user->hasVerifiedEmail())) {
                    throw new RuntimeException("Refusing to replace existing account for {$role}.");
                }

                $password = Str::password(22, symbols: false);
                $user->forceFill(['name' => $name, 'password' => $password, 'email_verified_at' => now()])->save();
                $user->syncRoles([$role]);
                $credentials[] = ucfirst($role)."\n".$email."\n".$password;
            }

            File::ensureDirectoryExists(dirname($file));
            $mask = umask(0077);
            try {
                if (File::put($file, implode("\n\n", $credentials)."\n") === false) {
                    throw new RuntimeException('Unable to save private login details.');
                }
            } finally {
                umask($mask);
            }
        });

        $this->info('Local credentials saved in '.$file);

        return self::SUCCESS;
    }
}
