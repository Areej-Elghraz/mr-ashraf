<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::create([
            'name' => 'Admin',
            'email' => 'areejelghraz@gmail.com',
            'phone' => '01064414760',
            'password' => Hash::make('Reej@mr-ashraf.com'),
            'email_verified_at' => now(),
        ]);

        $this->call([
            GovernorateSeeder::class,
            PlatformContentSeeder::class,
        ]);
    }
}
