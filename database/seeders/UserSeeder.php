<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // The password is public, so this account must never exist on a shared server.
        if (!app()->environment(['local', 'testing'])) {
            $this->command?->warn('UserSeeder skipped: it only runs in the local environment.');

            return;
        }

        \App\Models\User::create([
            'uuid' => \Illuminate\Support\Str::uuid(),
            'name' => 'Admin',
            'email' => 'admin@cn.net',
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
        ]);
    }
}
