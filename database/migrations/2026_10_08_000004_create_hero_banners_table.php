<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The single homepage Hero Banner.
 *
 * At most one row, enforced by the database: the primary key is a fixed, non-incrementing
 * id that may only be 1 (CHECK constraint on MySQL/MariaDB/PostgreSQL; BEFORE INSERT/UPDATE
 * triggers on SQLite, which cannot add a CHECK to an existing table). The row is only ever
 * created complete, so every content column is NOT NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hero_banners', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('title');
            $table->string('description');
            $table->string('image');
            $table->timestamps();
        });

        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                $name = 'hero_banners_single_row_'.strtolower($event);

                DB::unprepared(<<<SQL
                    CREATE TRIGGER {$name} BEFORE {$event} ON hero_banners
                    FOR EACH ROW WHEN NEW.id <> 1
                    BEGIN
                        SELECT RAISE(ABORT, 'hero_banners holds a single row (id = 1)');
                    END
                    SQL);
            }

            return;
        }

        DB::statement('ALTER TABLE hero_banners ADD CONSTRAINT hero_banners_single_row CHECK (id = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('hero_banners');
    }
};
