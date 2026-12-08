<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\PlanService;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class SubscriptionController extends Controller
{
    public function __construct(private PlanService $planService)
    {
    }


    public function index()
    {
        $businessId = session('business_id');
        $subscription = Subscription::where('business_id', $businessId)->first();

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
        $now = now();
        $periodEnd = $now->copy()->addMonth();
        $plan = Plan::findOrFail($request->plan_id);

        Subscription::create([
            'business_id' => session('business_id'),
            'plan_id' => $plan->id,
            'current_period_start' => $now,
            'current_period_end' => $periodEnd,
            'usage_reset_at' => $now,
            'starts_at' => $now,
            'ends_at' => $periodEnd,
            'status' => 'active',
        ]);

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

    public function cancel()
    {
        $business = auth()->user()->businesses()->where('businesses.id', session('business_id'))->firstOrFail();

        $business->subscription()->update(['status' => 'cancelled']);

        return redirect()->route('backend.admin.subscription.cancelled');
    }

    public function updateStatus(Request $request)
    {
        if (!auth()->user()->hasRole('super_admin')) {
            abort(403);
        }

        $request->validate([
            'subscription_id' => 'required|exists:subscriptions,id',
            'status' => 'required|in:active,cancelled,expired',
        ]);

        $subscription = Subscription::findOrFail($request->subscription_id);
        $subscription->update(['status' => $request->status]);

        // ✅ Stay on list page if requested
        if ($request->input('redirect_to') === 'list') {
            return redirect()->route('backend.admin.subscription.list')->with('success', 'Subscription status updated to ' . $request->status);
        }

        if ($request->status === 'cancelled') {
            return redirect()->route('backend.admin.subscription.cancelled')->with('success', 'Subscription cancelled');
        }
        if ($request->status === 'expired') {
            return redirect()->route('backend.admin.subscription.expired')->with('success', 'Subscription expired');
        }
        return back()->with('success', 'Subscription activated');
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
     * List all subscriptions across all businesses (super admin only).
     */
    public function list(Request $request)
    {
        abort_if(!auth()->user()->hasRole('super_admin'), 403);

        if ($request->ajax()) {

            $subscriptions = Subscription::query()->with(['business', 'plan'])->select('subscriptions.*');

            // Filters
            if ($request->filled('status')) {
                $subscriptions->where('status', $request->input('status'));
            }
            if ($request->filled('plan_id')) {
                $subscriptions->where('plan_id', $request->input('plan_id'));
            }

            // Sorting
            if ($request->has('order')) {
                $columnIndex = $request->input('order.0.column');
                $direction = $request->input('order.0.dir', 'asc');

                $columns = [
                    1 => 'business_id',
                    2 => 'plan_id',
                    3 => 'status',
                    4 => 'current_period_start',
                    5 => 'current_period_end',
                    6 => 'created_at',
                ];

                if (isset($columns[$columnIndex])) {
                    $subscriptions->orderBy($columns[$columnIndex], $direction);
                } else {
                    $subscriptions->orderBy('created_at', 'desc');
                }
            } else {
                $subscriptions->orderBy('created_at', 'desc');
            }

            // Global search
            if ($request->filled('search.value')) {
                $search = $request->input('search.value');
                $subscriptions->where(function ($q) use ($search) {
                    $q->where('status', 'like', "%{$search}%")
                        ->orWhereHas('business', fn($b) => $b->where('business_name', 'like', "%{$search}%"))
                        ->orWhereHas('plan', fn($p) => $p->where('name', 'like', "%{$search}%"));
                });
            }

            return DataTables::of($subscriptions)->addIndexColumn()

                ->addColumn('business', function ($data) {
                    if (!$data->business) {
                        return '<span class="text-muted">—</span>';
                    }
                    return '<div class="fw-semibold">' . e($data->business->business_name) . '</div>';
                })

                ->addColumn('plan', function ($data) {
                    if (!$data->plan) {
                        return '<span class="text-muted">—</span>';
                    }
                    return '<span class="badge bg-primary bg-opacity-10 text-primary">'
                        . e($data->plan->name) . '</span>';
                })

                ->addColumn('status', function ($data) {
                    $map = [
                        'active' => 'bg-success',
                        'cancelled' => 'bg-warning',
                        'expired' => 'bg-danger',
                    ];
                    $class = $map[$data->status] ?? 'bg-secondary';
                    return '<span class="badge ' . $class . '">' . ucfirst($data->status) . '</span>';
                })

                ->addColumn('period', function ($data) {
                    $start = $data->current_period_start
                        ? \Carbon\Carbon::parse($data->current_period_start)->format('d M Y')
                        : '—';
                    $end = $data->current_period_end
                        ? \Carbon\Carbon::parse($data->current_period_end)->format('d M Y')
                        : '—';
                    return '<small class="text-nowrap">' . $start . ' → ' . $end . '</small>';
                })

                ->addColumn('created_at', function ($data) {
                    return $data->created_at ? $data->created_at->format('d M Y, h:i A') : '—';
                })

                ->addColumn('action', function ($data) {
                    return '
                    <div class="btn-group">
                        <button type="button" class="btn btn-flat" data-toggle="dropdown">Action</button>
                        <button type="button" class="btn btn-flat dropdown-toggle dropdown-icon" data-toggle="dropdown"></button>
                        <div class="dropdown-menu dropdown-menu-right">
                            ' . $this->statusForm($data, 'active', 'Activate', 'fa-check', 'text-success') . '
                            ' . $this->statusForm($data, 'cancelled', 'Cancel', 'fa-ban', 'text-warning') . '
                            ' . $this->statusForm($data, 'expired', 'Expire', 'fa-clock', 'text-danger') . '
                        </div>
                    </div>';
                })

                ->rawColumns(['business', 'plan', 'status', 'period', 'action'])
                ->make(true);
        }

        $plans = Plan::orderBy('sort_order')->get(['id', 'name']);
        $statuses = ['active', 'cancelled', 'expired'];

        return view('backend.subscriptions.list', compact('plans', 'statuses'));
    }

    private function statusForm($data, string $status, string $label, string $icon, string $color): string
    {
        if ($data->status === $status) {
            return '';
        }
        return '
        <form action="' . route('backend.admin.subscription.update-status') . '" method="POST">
            ' . csrf_field() . method_field('PATCH') . '
            <input type="hidden" name="subscription_id" value="' . $data->id . '">
            <input type="hidden" name="status" value="' . $status . '">
            <input type="hidden" name="redirect_to" value="list">
            <button type="submit" class="dropdown-item">
                <i class="fas ' . $icon . ' ' . $color . ' mr-1"></i> ' . $label . '
            </button>
        </form>';
    }
}
