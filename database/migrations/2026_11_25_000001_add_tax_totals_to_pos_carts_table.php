<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_carts', function (Blueprint $table) {
            if (!Schema::hasColumn('pos_carts', 'further_tax')) {
                $table->decimal('further_tax', 10, 2)->default(0);
            }

            if (!Schema::hasColumn('pos_carts', 'row_total')) {
                $table->decimal('row_total', 12, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['further_tax', 'row_total'],
            fn (string $column) => Schema::hasColumn('pos_carts', $column)
        ));

        if ($columns !== []) {
            Schema::table('pos_carts', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
