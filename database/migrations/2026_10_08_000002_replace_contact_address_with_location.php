<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The free-form `location` replaces the structured address (country / city / place).
 *
 * up():
 * 1. Every row is checked BEFORE anything changes. The migration aborts (nothing written,
 *    nothing dropped) when a row's address would be lost or would not fit:
 *    - location already set AND address data present (never overwritten, never discarded);
 *    - the combined address is longer than 500 characters (never truncated).
 * 2. Rows with an empty location get the non-empty address parts joined by "، ".
 * 3. Only then are country, city and place dropped.
 *
 * down(): re-adds country / city / place as empty nullable columns. The combined text
 * stays in `location`; it is not split back (the original boundaries are not recoverable
 * from free-form text).
 */
return new class extends Migration
{
    private const ADDRESS_COLUMNS = ['country', 'city', 'place'];

    private const SEPARATOR = '، ';

    private const MAX_LENGTH = 500;

    public function up(): void
    {
        $present = array_values(array_filter(self::ADDRESS_COLUMNS, fn ($column) => Schema::hasColumn('contact_information', $column)));

        if ($present === []) {
            return;
        }

        $updates = [];
        $problems = [];

        foreach (DB::table('contact_information')->orderBy('id')->get() as $row) {
            $parts = [];
            foreach ($present as $column) {
                $value = trim((string) ($row->{$column} ?? ''));
                if ($value !== '') {
                    $parts[] = $value;
                }
            }

            if ($parts === []) {
                continue;
            }

            if (trim((string) ($row->location ?? '')) !== '') {
                $problems[] = "row {$row->id}: location is already set and the address would be lost";

                continue;
            }

            $combined = implode(self::SEPARATOR, $parts);

            if (mb_strlen($combined) > self::MAX_LENGTH) {
                $problems[] = "row {$row->id}: combined address is ".mb_strlen($combined).' characters (max '.self::MAX_LENGTH.')';

                continue;
            }

            $updates[$row->id] = $combined;
        }

        if ($problems !== []) {
            throw new RuntimeException('Contact address migration aborted; nothing was changed. Resolve manually: '.implode('; ', $problems).'.');
        }

        DB::transaction(function () use ($updates) {
            foreach ($updates as $id => $location) {
                DB::table('contact_information')->where('id', $id)->update(['location' => $location]);
            }
        });

        Schema::table('contact_information', function (Blueprint $table) use ($present) {
            $table->dropColumn($present);
        });
    }

    public function down(): void
    {
        $after = 'email';

        foreach (self::ADDRESS_COLUMNS as $column) {
            if (! Schema::hasColumn('contact_information', $column)) {
                Schema::table('contact_information', function (Blueprint $table) use ($column, $after) {
                    $table->string($column)->nullable()->after($after);
                });
            }

            $after = $column;
        }
    }
};
