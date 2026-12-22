<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([CategorySeeder::class, PageSeeder::class]);

        // Initial admin from .env (ADMIN_EMAIL / ADMIN_PASSWORD). You can also run: php artisan site:admin
        if (config('site.admin_email') && config('site.admin_password')) {
            $user = User::query()->firstOrNew(['email' => config('site.admin_email')]);
            if (! $user->exists) {
                $user->forceFill([
                    'name' => 'Admin',
                    'password' => Hash::make(config('site.admin_password')),
                    'is_admin' => true,
                ])->save();
                $this->command?->info('Admin user created: '.$user->email);
            }
        }

        if (app()->environment('local') && $this->command?->confirm('Add demo movies?', false)) {
            $this->call(DemoSeeder::class);
        }
    }
}
