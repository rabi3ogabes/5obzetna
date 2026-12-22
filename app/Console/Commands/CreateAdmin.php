<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'site:admin {email?} {--name=Admin}';

    protected $description = 'Create an admin account (or reset an existing admin password)';

    public function handle(): int
    {
        $email = $this->argument('email') ?: $this->ask('Admin email');
        $password = $this->secret('Password (min 10 chars, upper & lower case, a number)');

        $v = Validator::make(compact('email', 'password'), [
            'email' => ['required', 'email'],
            'password' => ['required', Password::min(10)->mixedCase()->numbers()],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $user->name ?: $this->option('name'),
            'password' => Hash::make($password),
            'is_admin' => true,
        ])->save();

        $this->info(($user->wasRecentlyCreated ? 'Admin created: ' : 'Admin password updated: ').$email);
        $this->line('Login at: '.url(config('site.admin_path').'/login'));

        return self::SUCCESS;
    }
}
