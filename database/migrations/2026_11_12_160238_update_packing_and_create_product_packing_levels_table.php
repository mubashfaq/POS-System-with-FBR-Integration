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
        // 1. Drop contains_qty and base_qty from packing_levels
        Schema::table('packing_levels', function (Blueprint $table) {
            if (Schema::hasColumn('packing_levels', 'contains_qty')) {
                $table->dropColumn('contains_qty');
            }
            if (Schema::hasColumn('packing_levels', 'base_qty')) {
                $table->dropColumn('base_qty');
            }
        });

        // 2. Drop product_unit_prices table if it exists
        Schema::dropIfExists('product_unit_prices');

        // 3. Create product_packing_levels table
        if (!Schema::hasTable('product_packing_levels')) {
            Schema::create('product_packing_levels', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->unsignedBigInteger('packing_id')->index();
                $table->unsignedBigInteger('unit_id')->index();
                $table->unsignedTinyInteger('level');
                $table->decimal('contains_qty', 14, 4)->nullable();
                $table->decimal('base_qty', 14, 4)->default(1);
                $table->timestamps();

                $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
                $table->foreign('packing_id')->references('id')->on('packings')->onDelete('cascade');
                $table->foreign('unit_id')->references('id')->on('units')->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_packing_levels');

        Schema::table('packing_levels', function (Blueprint $table) {
            if (!Schema::hasColumn('packing_levels', 'contains_qty')) {
                $table->decimal('contains_qty', 14, 4)->nullable();
            }
            if (!Schema::hasColumn('packing_levels', 'base_qty')) {
                $table->decimal('base_qty', 14, 4)->nullable();
            }
        });
    }
};
