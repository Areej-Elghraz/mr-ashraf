<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('deletion_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('blockable_type');
            $table->unsignedBigInteger('blockable_id');
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['blockable_type', 'blockable_id', 'source_type', 'source_id'],
                'unique_deletion_block'
            );
            $table->index(['source_type', 'source_id'], 'idx_deletion_source');
            $table->index(['blockable_type', 'blockable_id'], 'idx_deletion_blockable');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deletion_blocks');
    }
};
