<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * English names previously seeded by GovernorateSeeder => canonical Arabic names
     * (frozen copy: a migration must not depend on the current seeder).
     */
    private const NAMES = [
        'Cairo' => 'القاهرة',
        'Giza' => 'الجيزة',
        'Alexandria' => 'الإسكندرية',
        'Dakahlia' => 'الدقهلية',
        'Red Sea' => 'البحر الأحمر',
        'Beheira' => 'البحيرة',
        'Fayoum' => 'الفيوم',
        'Gharbiya' => 'الغربية',
        'Ismailia' => 'الإسماعيلية',
        'Menofia' => 'المنوفية',
        'Minya' => 'المنيا',
        'Qaliubiya' => 'القليوبية',
        'New Valley' => 'الوادي الجديد',
        'Suez' => 'السويس',
        'Aswan' => 'أسوان',
        'Assiut' => 'أسيوط',
        'Beni Suef' => 'بني سويف',
        'Port Said' => 'بورسعيد',
        'Damietta' => 'دمياط',
        'Sharkia' => 'الشرقية',
        'South Sinai' => 'جنوب سيناء',
        'Kafr Al sheikh' => 'كفر الشيخ',
        'Matrouh' => 'مطروح',
        'Luxor' => 'الأقصر',
        'Qena' => 'قنا',
        'North Sinai' => 'شمال سيناء',
        'Sohag' => 'سوهاج',
    ];

    /**
     * Rename existing rows IN PLACE so their ids (referenced by product_delivery_areas)
     * are preserved. If both spellings already exist, the English row is merged into the
     * Arabic one (delivery areas re-pointed, no duplicate pivot rows) and removed.
     * A fresh database has no rows here; GovernorateSeeder creates the Arabic names.
     */
    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::NAMES as $english => $arabic) {
                $this->rename($english, $arabic);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (self::NAMES as $english => $arabic) {
                $this->rename($arabic, $english);
            }
        });
    }

    private function rename(string $from, string $to): void
    {
        $fromId = DB::table('governorates')->where('name', $from)->value('id');

        if ($fromId === null) {
            return;
        }

        $toId = DB::table('governorates')->where('name', $to)->value('id');

        if ($toId === null) {
            DB::table('governorates')->where('id', $fromId)->update(['name' => $to, 'updated_at' => now()]);

            return;
        }

        // Merge: keep the row that already has the target name.
        DB::table('product_delivery_areas')
            ->where('governorate_id', $fromId)
            ->whereNotIn('product_id', DB::table('product_delivery_areas')->select('product_id')->where('governorate_id', $toId))
            ->update(['governorate_id' => $toId]);
        DB::table('product_delivery_areas')->where('governorate_id', $fromId)->delete();
        DB::table('governorates')->where('id', $fromId)->delete();
    }
};
