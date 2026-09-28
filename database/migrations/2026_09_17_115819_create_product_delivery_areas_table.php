<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_delivery_areas', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained();
            $table->foreignId('governorate_id')->constrained();

            $table->unique(['product_id', 'governorate_id']);
            $table->index('product_id');
            $table->index('governorate_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_delivery_areas');
    }
};
