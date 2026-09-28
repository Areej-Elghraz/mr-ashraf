<?php

namespace Database\Seeders;

use App\Models\Governorate;
use Illuminate\Database\Seeder;

class GovernorateSeeder extends Seeder
{
    public function run(): void
    {
        $governorates = [
            'Cairo', 'Giza', 'Alexandria', 'Dakahlia', 'Red Sea', 'Beheira',
            'Fayoum', 'Gharbiya', 'Ismailia', 'Menofia', 'Minya', 'Qaliubiya',
            'New Valley', 'Suez', 'Aswan', 'Assiut', 'Beni Suef', 'Port Said',
            'Damietta', 'Sharkia', 'South Sinai', 'Kafr Al sheikh', 'Matrouh',
            'Luxor', 'Qena', 'North Sinai', 'Sohag',
        ];

        foreach ($governorates as $gov) {
            Governorate::firstOrCreate(['name' => $gov]);
        }
    }
}
