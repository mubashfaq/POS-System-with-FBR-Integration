<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire';
    protected $description = 'Expire subscriptions whose one-month billing period has ended.';

    public function handle(): int
    {
        $due = Subscription::dueForExpiration()->get();

        if ($due->isEmpty()) {
            $this->info('No subscriptions due for expiration.');
            Log::channel('subscription')->info('Subscription expiry schedule running');
            return self::SUCCESS;
        }

        foreach ($due as $subscription) {
            try {
                $subscription->update(['status' => 'expired']);

                $this->line("Expired: Business #{$subscription->business_id}");
                Log::channel('subscription')->info('Subscription expired', [
                    'subscription_id' => $subscription->id,
                    'business_id' => $subscription->business_id,
                    'period_end' => $subscription->current_period_end,
                ]);
            } catch (\Throwable $e) {
                $this->error("Failed to expire subscription #{$subscription->id}: {$e->getMessage()}");
                Log::channel('subscription')->error('Subscription expiry failed', [
                    'subscription_id' => $subscription->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Done. Expired {$due->count()} subscription(s).");
        return self::SUCCESS;
    }
}
