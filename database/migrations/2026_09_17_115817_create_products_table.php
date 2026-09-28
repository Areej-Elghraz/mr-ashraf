<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('category_id')->constrained();

            $table->string('name');
            $table->decimal('price', 10, 2);
            $table->text('description')->nullable();

            // Delivery
            $table->boolean('delivery_available')->default(false);
            $table->integer('delivery_from_days')->nullable();
            $table->integer('delivery_to_days')->nullable();

            // Specifications
            $table->string('base_material')->nullable();
            $table->string('color')->nullable();
            $table->decimal('width', 10, 2)->nullable();
            $table->decimal('height', 10, 2)->nullable();
            $table->string('style_pattern')->nullable();
            $table->unsignedInteger('pieces_count')->nullable();
            $table->string('manufacturing_origin_country')->nullable();

            // Visibility flags
            $table->boolean('base_material_visible')->default(true);
            $table->boolean('color_visible')->default(true);
            $table->boolean('size_visible')->default(true);
            $table->boolean('style_pattern_visible')->default(true);
            $table->boolean('pieces_count_visible')->default(true);
            $table->boolean('manufacturing_origin_country_visible')->default(true);

            // Logic fields
            $table->timestamp('new_until')->nullable();
            $table->timestamp('featured_from')->nullable();
            $table->timestamp('featured_until')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('supplier_id');
            $table->index('category_id');
            $table->index('new_until');
            $table->index('featured_from');
            $table->index('featured_until');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
