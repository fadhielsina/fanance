<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Seed the super admin account.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'fadhiel@superadmin.com'],
            [
                'name' => 'Fadhiel',
                'password' => 'bismillah',
                'email_verified_at' => now(),
            ],
        );
    }
}
