<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'opolmenro.docs@gmail.com'],
            [
                'name' => 'Admin',
                'password' => 'Menro_2323',
                'role' => 'admin',
                'email_verified_at' => now(),
            ],
        );
    }
}
