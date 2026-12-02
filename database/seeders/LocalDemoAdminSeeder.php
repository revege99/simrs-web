<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class LocalDemoAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->isLocal()) {
            return;
        }

        User::firstOrCreate(
            ['email' => config('simrs.demo_login_email')],
            [
                'name' => 'Admin Demo',
                'password' => 'superadmin',
                'email_verified_at' => now(),
            ],
        );
    }
}
