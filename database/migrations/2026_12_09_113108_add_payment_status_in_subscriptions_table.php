
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up(): void
    {
        // Fix invalid zero-date defaults
        DB::statement("
            ALTER TABLE subscriptions
            MODIFY current_period_end TIMESTAMP NULL DEFAULT NULL,
            MODIFY usage_reset_at TIMESTAMP NULL DEFAULT NULL,
            MODIFY starts_at TIMESTAMP NULL DEFAULT NULL
        ");

        // Add payment status
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->enum('payment_status', ['paid', 'due'])
                ->default('due')
                ->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('payment_status');
        });
    }
};
