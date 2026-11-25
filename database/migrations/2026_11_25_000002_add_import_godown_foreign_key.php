<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $foreignKeys = Schema::getForeignKeys('imports');
        $hasGodownForeignKey = collect($foreignKeys)->contains(
            fn (array $foreignKey) => $foreignKey['columns'] === ['godown_id']
                && $foreignKey['foreign_table'] === 'godowns'
        );

        if (! $hasGodownForeignKey) {
            Schema::table('imports', function (Blueprint $table) {
                $table->foreign('godown_id')->references('id')->on('godowns')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropForeign(['godown_id']);
        });
    }
};
