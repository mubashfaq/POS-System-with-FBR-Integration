<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\PlanService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class SubscriptionController extends Controller
{
    public function __construct(private PlanService $planService)
    {
    }

    public function index()
    {
        $businessId = session('business_id');
        Subscription::where('business_id', $businessId)
            ->where('status', 'active')
            ->where('current_period_end', '<=', now())
            ->update(['status' => 'expired']);

        $subscription = Subscription::where('business_id', $businessId)->latest('id')->first();

        try {
            $usage = $this->planService->usageFor($businessId);
            $businessType = $this->planService->businessType($businessId);
        } catch (\Exception $e) {
            return redirect()->route('backend.admin.plans.choose')->with('info', 'Please select a plan to get started.');
        }

        return view('backend.subscriptions.index', compact('usage', 'subscription', 'businessType'));
    }

    public function store(Request $request)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403);
        }
        $request->validate([
            'plan_id' => 'required|exists:plans,id',
        ]);

        $plan = Plan::findOrFail($request->plan_id);
        $this->startSubscription(session('business_id'), $plan);

        return redirect()->route('backend.admin.subscription.index')
            ->with('success', "Welcome to the {$plan->name} plan! Your subscription is now active.");
    }

    public function changePlan(Request $request)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403);
        }
        $request->validate([
            'plan_id' => 'required|exists:plans,id',
        ]);

        $businessId = session('business_id');
        $newPlan = Plan::findOrFail($request->plan_id);

        $currentPlanId = $this->planService->getSubscription($businessId)->plan_id;
        if ($currentPlanId === $newPlan->id) {
            return back()->with('info', 'You are already on this plan.');
        }

        $result = $this->planService->changePlan($newPlan, $businessId);

        return redirect()->route('backend.admin.subscription.index')->with('success', $result['message'])->with('warning', $result['warning']);
    }

    public function cancel(Request $request)
    {
        $data = $request->validate([
            'cancellation_reason' => 'required|string|max:2000',
        ]);

        $business = auth()->user()->businesses()->where('businesses.id', session('business_id'))->firstOrFail();
        $activeSubscriptions = Subscription::where('business_id', $business->id)
            ->where('status', 'active');

        if (!$activeSubscriptions->exists()) {
            return redirect()->route('backend.admin.subscription.index')
                ->with('info', 'There is no active subscription to cancel.');
        }

        DB::transaction(function () use ($business, $data) {
            Subscription::where('business_id', $business->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'cancelled',
                    'cancellation_reason' => $data['cancellation_reason'],
                ]);
        });

        return redirect()->route('backend.admin.subscription.index')
            ->with('success', 'Subscription cancelled.');
    }

    public function updateStatus(Request $request)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403);
        }

        $request->validate([
            'subscription_id' => 'required|exists:subscriptions,id',
            'status' => 'required|in:active,cancelled',
            'cancellation_reason' => 'required_if:status,cancelled|nullable|string|max:2000',
        ]);

        $subscription = Subscription::findOrFail($request->subscription_id);

        if ($request->status === 'active') {
            // Reactivation starts a new billing period.
            $this->startSubscription($subscription->business_id, $subscription->plan);
            $message = 'Subscription activated (new period started).';
        } else {
            DB::transaction(function () use ($subscription, $request) {
                // Older activations may have left multiple active rows for one business.
                Subscription::where('business_id', $subscription->business_id)
                    ->where('status', 'active')
                    ->update([
                        'status' => $request->status,
                        'cancellation_reason' => $request->status === 'cancelled'
                            ? $request->cancellation_reason
                            : null,
                    ]);

                $subscription->update([
                    'status' => $request->status,
                    'cancellation_reason' => $request->status === 'cancelled'
                        ? $request->cancellation_reason
                        : null,
                ]);
            });
            $message = 'Subscription status updated to ' . $request->status;
        }

        if ($request->input('redirect_to') === 'list') {
            return redirect()->route('backend.admin.subscription.list')->with('success', $message);
        }

        if ($request->status === 'cancelled') {
            return redirect()->route('backend.admin.subscription.cancelled')->with('success', 'Subscription cancelled');
        }
        return back()->with('success', 'Subscription activated');
    }

    /**
     * Assign / re-activate from the modal (works for businesses with no subscription too).
     */
    public function activate(Request $request)
    {
        abort_if(!auth()->user()->hasRole('super_admin'), 403);

        $data = $request->validate([
            'business_id' => 'required|exists:businesses,id',
            'plan_id' => 'required|exists:plans,id',
        ]);

        $this->startSubscription($data['business_id'], Plan::findOrFail($data['plan_id']));

        return redirect()->route('backend.admin.subscription.list')->with('success', 'Subscription activated (new period started).');
    }

    public function updatePayment(Request $request, Subscription $subscription)
    {
        abort_if(!auth()->user()->hasRole('super_admin'), 403);

        $data = $request->validate([
            'payment_status' => 'required|in:paid,due',
        ]);

        $subscription->update($data);

        return back()->with('success', 'Payment status updated to ' . $data['payment_status'] . '.');
    }

    public function cancelled()
    {
        return view('backend.subscriptions.cancelled');
    }

    public function expired()
    {
        return view('backend.subscriptions.expired');
    }

    /**
     * List all businesses with their LATEST subscription (super admin only).
     */
    public function list(Request $request)
    {
        abort_if(!auth()->user()->hasRole('super_admin'), 403);

        // Lazy expiry: no scheduler needed
        Subscription::dueForExpiration()->update(['status' => 'expired']);

        if ($request->ajax()) {

            // Latest subscription id per business
            $latest = Subscription::query()
                ->selectRaw('business_id, MAX(id) as latest_id')
                ->groupBy('business_id');

            // Start from businesses so those WITHOUT a subscription are included
            $rows = Business::query()
                ->leftJoinSub($latest, 'latest', 'latest.business_id', '=', 'businesses.id')
                ->leftJoin('subscriptions', 'subscriptions.id', '=', 'latest.latest_id')
                ->leftJoin('plans', 'plans.id', '=', 'subscriptions.plan_id')
                ->select([
                    'businesses.id as business_id',
                    'businesses.business_name',
                    'subscriptions.id as subscription_id',
                    'subscriptions.plan_id',
                    'subscriptions.status',
                    'subscriptions.cancellation_reason',
                    'subscriptions.payment_status',
                    'subscriptions.current_period_start',
                    'subscriptions.current_period_end',
                    'plans.name as plan_name',
                    DB::raw('COALESCE(subscriptions.created_at, businesses.created_at) as row_created_at'),
                ]);

            // Filters
            if ($request->filled('status')) {
                $request->status === 'none'
                    ? $rows->whereNull('subscriptions.id')
                    : $rows->where('subscriptions.status', $request->status);
            }
            if ($request->filled('plan_id')) {
                $rows->where('subscriptions.plan_id', $request->plan_id);
            }

            return DataTables::of($rows)
                ->addIndexColumn()
                ->orderColumn('business', 'businesses.business_name $1')
                ->orderColumn('plan', 'plans.name $1')
                ->orderColumn('status', 'subscriptions.status $1')
                ->orderColumn('payment', 'subscriptions.payment_status $1')
                ->orderColumn('created_at', 'row_created_at $1')
                ->filter(function ($query) use ($request) {
                    if ($request->filled('search.value')) {
                        $s = $request->input('search.value');
                        $query->where(function ($q) use ($s) {
                            $q->where('businesses.business_name', 'like', "%{$s}%")
                                ->orWhere('plans.name', 'like', "%{$s}%")
                                ->orWhere('subscriptions.status', 'like', "%{$s}%");
                        });
                    }
                })

                ->addColumn('business', fn($d) =>
                    '<div class="fw-semibold">' . e($d->business_name) . '</div>')

                ->addColumn('plan', fn($d) => $d->plan_name
                    ? '<span class="badge bg-primary bg-opacity-10 text-primary">' . e($d->plan_name) . '</span>'
                    : '<span class="text-muted">—</span>')

                ->addColumn('status', function ($d) {
                    if (!$d->subscription_id) {
                        return '<span class="badge bg-secondary">No subscription</span>';
                    }
                    $map = ['active' => 'bg-success', 'cancelled' => 'bg-warning', 'expired' => 'bg-danger'];
                    return '<span class="badge ' . ($map[$d->status] ?? 'bg-secondary') . '">' . ucfirst($d->status) . '</span>';
                })

                ->addColumn('cancellation_reason', function ($d) {
                    return $d->status === 'cancelled' && filled($d->cancellation_reason)
                        ? '<span title="' . e($d->cancellation_reason) . '">' . e(mb_strimwidth($d->cancellation_reason, 0, 90, '…')) . '</span>'
                        : '<span class="text-muted">—</span>';
                })

                ->addColumn('period', function ($d) {
                    if (!$d->subscription_id) {
                        return '—';
                    }
                    $start = $d->current_period_start ? Carbon::parse($d->current_period_start)->format('d M Y') : '—';
                    $end = $d->current_period_end ? Carbon::parse($d->current_period_end)->format('d M Y') : '—';
                    return '<small class="text-nowrap">' . $start . ' → ' . $end . '</small>';
                })

                // U = used, R = remaining
                ->addColumn('usage', function ($d) {
                    if (!$d->subscription_id) {
                        return '—';
                    }
                    $inv = $this->planService->usageFor($d->business_id)['invoices'];
                    $fmt = fn($i) => 'U: <b>' . $i['used'] . '</b> / R: <b>' . ($i['unlimited'] ? '∞' : $i['remaining']) . '</b>';

                    if ($inv['mode'] === 'shared') {
                        return '<small class="text-nowrap">' . $fmt($inv) . '</small>';
                    }
                    return '<small class="text-nowrap">POS ' . $fmt($inv['pos'])
                        . '<br>Digital ' . $fmt($inv['digital']) . '</small>';
                })

                ->addColumn('payment', function ($d) {
                    if (!$d->subscription_id) {
                        return '—';
                    }
                    return $d->payment_status === 'paid'
                        ? '<span class="badge bg-success">Paid</span>'
                        : '<span class="badge bg-danger">Due</span>';
                })

                ->addColumn('created_at', fn($d) => $d->row_created_at
                    ? Carbon::parse($d->row_created_at)->format('d M Y, h:i A')
                    : '—')

                ->addColumn('action', fn($d) => $this->actionMenu($d))
                ->rawColumns(['business', 'plan', 'status', 'cancellation_reason', 'period', 'usage', 'payment', 'action'])
                ->make(true);
        }

        $plans = Plan::orderBy('sort_order')->get(['id', 'name']);
        $statuses = ['active', 'cancelled', 'expired', 'none'];

        return view('backend.subscriptions.list', compact('plans', 'statuses'));
    }

    /** Always creates a NEW subscription row. */
    private function startSubscription(int $businessId, Plan $plan): Subscription
    {
        return DB::transaction(function () use ($businessId, $plan) {
            $latest = Subscription::where('business_id', $businessId)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($latest && $latest->status === 'active' && $latest->current_period_end?->isFuture()) {
                abort(422, 'This business already has an active subscription.');
            }

            $now = now();

            return Subscription::create([
                'business_id' => $businessId,
                'plan_id' => $plan->id,
                'current_period_start' => $now,
                'current_period_end' => $now->copy()->addMonth(),
                'usage_reset_at' => $now,
                'starts_at' => $now,
                'ends_at' => $now->copy()->addMonth(),
                'status' => 'active',
                'payment_status' => 'due',
            ]);
        });
    }

    private function actionMenu($d): string
    {
        $items = '';

        if ($d->status === 'active') {
            $items .= '<button type="button" class="dropdown-item js-cancel-subscription"
                    data-toggle="modal" data-target="#cancelSubscriptionModal"
                    data-subscription-id="' . $d->subscription_id . '"
                    data-business-name="' . e($d->business_name) . '">
                    <i class="fas fa-ban text-warning mr-1"></i> Cancel</button>';
        } else {
            // cancelled / expired / no subscription → creates a NEW row
            $label = $d->subscription_id ? 'Activate (new period)' : 'Assign plan';
            $items .= '<button type="button" class="dropdown-item js-activate"
                    data-toggle="modal" data-target="#activateModal"
                    data-business-id="' . $d->business_id . '"
                    data-business-name="' . e($d->business_name) . '"
                    data-plan-id="' . ($d->plan_id ?? '') . '">
                    <i class="fas fa-check text-success mr-1"></i> ' . $label . '</button>';
        }

        if ($d->subscription_id) {
            $new = $d->payment_status === 'paid' ? 'due' : 'paid';
            $items .= '
            <form action="' . route('backend.admin.subscription.update-payment', $d->subscription_id) . '" method="POST">
                ' . csrf_field() . method_field('PATCH') . '
                <input type="hidden" name="payment_status" value="' . $new . '">
                <button type="submit" class="dropdown-item">
                    <i class="fas fa-money-bill text-primary mr-1"></i> Mark as ' . ucfirst($new) . '
                </button>
            </form>';
        }

        return '<div class="btn-group">
            <button type="button" class="btn btn-flat" data-toggle="dropdown">Action</button>
            <button type="button" class="btn btn-flat dropdown-toggle dropdown-icon" data-toggle="dropdown"></button>
            <div class="dropdown-menu dropdown-menu-right">' . $items . '</div>
        </div>';
    }

}
