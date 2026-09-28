<?php

namespace Database\Seeders;

use App\Models\AppLink;
use App\Models\ContactInformation;
use App\Models\PlatformStatistic;
use App\Models\SocialLink;
use Illuminate\Database\Seeder;

class PlatformContentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Contact Information Singleton
        ContactInformation::firstOrCreate([]);

        // 2. Platform Statistics Singleton
        PlatformStatistic::firstOrCreate([]);

        // 3. Fixed Social Links
        $socialPlatforms = ['facebook', 'x', 'instagram'];
        foreach ($socialPlatforms as $platform) {
            SocialLink::firstOrCreate(
                ['platform' => $platform],
                ['url' => null, 'is_visible' => true]
            );
        }

        // 4. Fixed App Links
        $appPlatforms = ['android', 'ios'];
        foreach ($appPlatforms as $platform) {
            AppLink::firstOrCreate(
                ['platform' => $platform],
                ['url' => null, 'is_visible' => true]
            );
        }
    }
}
