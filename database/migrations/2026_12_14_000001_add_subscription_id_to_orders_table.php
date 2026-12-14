<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('subscription_id')
                ->nullable()
                ->after('business_id')
                ->constrained('subscriptions')
                ->nullOnDelete();
        });

        // Attribute existing invoices to the most recent subscription period
        // that had started when the invoice was created.
        DB::table('orders')
            ->whereNull('subscription_id')
            ->whereNotNull('business_id')
            ->orderBy('id')
            ->chunkById(500, function ($orders) {
                foreach ($orders as $order) {
                    if (!$order->created_at) {
                        continue;
                    }

                    $subscriptionId = DB::table('subscriptions')
                        ->where('business_id', $order->business_id)
                        ->whereNotNull('current_period_start')
                        ->where('current_period_start', '<=', $order->created_at)
                        ->orderByDesc('current_period_start')
                        ->orderByDesc('id')
                        ->value('id');

                    if ($subscriptionId) {
                        DB::table('orders')
                            ->where('id', $order->id)
                            ->update(['subscription_id' => $subscriptionId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subscription_id');
        });
    }
};
