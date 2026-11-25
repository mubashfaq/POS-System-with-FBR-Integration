<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'fbr_invoice_no')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('fbr_invoice_no')->nullable()->after('invoice_environment');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'fbr_invoice_no')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('fbr_invoice_no');
            });
        }
    }
};
