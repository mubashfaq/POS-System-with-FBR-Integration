<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
/**
 * Middleware to block access if the business has no active subscription.
 *
 * Exempt routes (always allowed through):
 *   - /subscription/* (manage subscription)
 *   - /plans          (view/choose a plan)
 *   - /logout
 */
class CheckSubscriptionStatus
{
    // Routes that are always accessible regardless of subscription status
    private array $exempt = [
        'backend.admin.subscription.*',
        'backend.admin.plans.choose',
        'logout',
    ];

    public function handle(Request $request, Closure $next): mixed
    {
        // Skip for guests
        if (!auth()->check()) {
            return $next($request);
        }

        $user = auth()->user();

        // ✅ SUPER ADMIN → skip subscription check
        if ($user->hasRole('super_admin')) {
            return $next($request);
        }

        // Skip exempt routes
        foreach ($this->exempt as $pattern) {
            if ($request->routeIs($pattern)) {
                return $next($request);
            }
        }

        $businessId = session('business_id');

        if (!$businessId) {
            return $next($request);
        }

        $business = $user->businesses()
            ->where('businesses.id', $businessId)
            ->first();

        if (!$business) {
            return $next($request);
        }

        $subscription = $business->subscription;

        if (!$subscription) {
            $latest = \App\Models\Subscription::where('business_id', $businessId)
                ->latest('id')
                ->first();

            if ($latest) {
                if (
                    $latest->status === 'active' &&
                    $latest->current_period_end &&
                    $latest->current_period_end->lte(now())
                ) {
                    $latest->update(['status' => 'expired']);
                }

                return redirect()->route('backend.admin.subscription.index');
            }

            return redirect()->route('backend.admin.plans.choose')
                ->with('warning', 'Please activate a plan to continue.');
        }

        return $next($request);
    }
}
