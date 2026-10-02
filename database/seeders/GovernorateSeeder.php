<?php

namespace Database\Seeders;

use App\Models\Governorate;
use Illuminate\Database\Seeder;

class GovernorateSeeder extends Seeder
{
    /**
     * Canonical Egyptian governorate names (Arabic). Existing databases seeded with the
     * former English names are renamed in place by the 2026_10_02 governorates migration.
     */
    public const NAMES = [
        'القاهرة', 'الجيزة', 'الإسكندرية', 'الدقهلية', 'البحر الأحمر', 'البحيرة',
        'الفيوم', 'الغربية', 'الإسماعيلية', 'المنوفية', 'المنيا', 'القليوبية',
        'الوادي الجديد', 'السويس', 'أسوان', 'أسيوط', 'بني سويف', 'بورسعيد',
        'دمياط', 'الشرقية', 'جنوب سيناء', 'كفر الشيخ', 'مطروح',
        'الأقصر', 'قنا', 'شمال سيناء', 'سوهاج',
    ];

    public function run(): void
    {
        foreach (self::NAMES as $name) {
            Governorate::firstOrCreate(['name' => $name]);
        }
    }
}
