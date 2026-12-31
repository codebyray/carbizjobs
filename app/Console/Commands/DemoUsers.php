<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DemoEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class DemoUsers extends Command
{
    protected $signature = 'users:demo {--recruiter : Manage a separate employer login for hiring team invitations} {--remove : Remove the selected test logins}';

    protected $description = 'Create verified test accounts with random passwords';

    private const ACCOUNTS = [
        'admin' => ['Taylor Admin', 'admin@carbizjobs.invalid'],
        'candidate' => ['Casey Candidate', 'candidate@carbizjobs.invalid'],
        'employer' => ['Jamie Employer', DemoJobs::OWNER],
    ];

    public function handle(): int
    {
        if (! DemoEnvironment::enabled() && ! app()->environment('testing')) {
            $this->error('Test logins are only available in local, dev, staging and tests.');

            return self::FAILURE;
        }

        $recruiter = $this->option('recruiter');
        $accounts = $recruiter ? ['employer' => ['Robin Recruiter', 'recruiter@carbizjobs.invalid']] : self::ACCOUNTS;
        $directory = app()->environment('testing') ? 'framework/testing/' : 'app/private/';
        $file = storage_path($directory.($recruiter ? 'demo-recruiter.txt' : 'demo-logins.txt'));
        if ($this->option('remove')) {
            DB::transaction(function () use ($accounts): void {
                foreach ($accounts as [$name, $email]) {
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
        DB::transaction(function () use (&$credentials, $file, $accounts): void {
            foreach ($accounts as $role => [$name, $email]) {
                $user = User::firstOrNew(['email' => $email]);
                if ($user->exists && ! ($email === DemoJobs::OWNER && $user->name === 'Local preview' && ! $user->hasVerifiedEmail())) {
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

        $this->info('Demo credentials saved in '.$file);

        return self::SUCCESS;
    }
}
