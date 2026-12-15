<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessCounter;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderLog;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Services\Pos\OrderLineCalculator;
use App\Services\UomConverter;
use App\Models\PosCart;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\FbrTokenService;
use App\Services\DuplicateOrderService;
use App\Exceptions\{FbrRejectedException, InsufficientStockException};
use App\Services\Pos\PosOrderService;
use App\Services\Pos\FifoStockService;
use App\Trait\HandlesDigitalInvoice;

class OrderController extends Controller
{
    use HandlesDigitalInvoice;

    protected $duplicateOrderService;

    public function __construct(
        DuplicateOrderService $duplicateOrderService,
        private PosOrderService $orders,
        private OrderLineCalculator $calculator,
        private FifoStockService $stockService   // new
    ) {
        $this->duplicateOrderService = $duplicateOrderService;
    }
    /**
     * Display a listing of the resource.
     */

    public function index(Request $request)
    {
        $businessId = $request->attributes->get('business')->id;

        if (!$businessId) {
            return response()->json([
                'status' => false,
                'message' => 'No business selected'
            ], 422);
        }

        $perPage = $request->get('per_page', 10);

        $orders = Order::with([
            'customer:id,name,address,ntn_cnic,phone,is_registered',

            'products' => function ($query) {
                $query->where('is_accessory', 0)
                    ->select(
                        'id',
                        'order_id',
                        'product_id',
                        'quantity',
                        'price',
                        'total',
                        'sale_tax',
                        'further_tax'
                    );
            },

            'products.product:id,name'
        ])
            ->where('business_id', $businessId)
            ->latest()
            ->paginate($perPage);

        $fbrIntegration = DB::table('fbr_tokens')
            ->where('business_id', $businessId)
            ->value('fbr_integration');

        $data = $orders->getCollection()->map(function ($order) use ($fbrIntegration) {
            return [
                'id' => $order->id,
                'sale_id' => "#" . $order->id,
                'customer' => $order->customer ? [
                    'name' => $order->customer->name,
                    'address' => $order->customer->address,
                    'ntn_cnic' => $order->customer->ntn_cnic,
                    'phone' => $order->customer->phone,
                    'is_registered' => $order->customer->is_registered,
                ] : null,
                'items_count' => $order->total_item,
                'items' => $order->products->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product->name ?? '-',
                        'quantity' => (float) $item->quantity,
                        'price' => (float) $item->price,
                        'discounted_price' => (float) $item->discounted_price,
                        'sale_tax' => (float) ($item->sale_tax ?? 0),
                        'further_tax' => (float) ($item->further_tax ?? 0),
                        'total' => (float) $item->total,
                    ];
                }),

                'sub_total' => (float) $order->sub_total,
                'total_sale_tax' => (float) ($order->total_sale_tax ?? 0),
                'total_further_tax' => (float) ($order->total_further_tax ?? 0),
                'discount' => (float) $order->discount,
                'total' => (float) $order->total,
                'paid' => (float) $order->paid,
                'due' => (float) $order->due,

                'type' => $order->type,
                'type_label' => $order->type == 'pos_invoice' ? 'POS' : 'Digital',

                'payment_status' => $order->status ? 'paid' : 'due',

                'fbr_status' => $this->getFbrStatus($order, $fbrIntegration),
                'fbr_invoice_no' => $fbrIntegration == 'enabled'
                    ? $order->fbr_invoice_no
                    : null,

                'date' => $order->created_at->format('Y-m-d'),
            ];
        });

        return response()->json([
            'status' => true,
            'message' => 'Orders fetched successfully',
            'data' => $data,
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ]
        ]);
    }

    private function getFbrStatus($order, $integration)
    {
        if (!$integration) {
            return 'not_integrated';
        }

        // 🚫 Disabled
        if ($integration == 'disabled') {
            return 'disabled';
        }

        // ✅ Submitted
        if ($order->api_status == 200 && empty($order->error_code)) {
            return 'submitted';
        }

        // ❌ Invalid
        if ($order->api_status == 200 && !empty($order->error_code)) {
            return 'invalid_data';
        }

        // ⚠️ Failed
        return 'failed';
    }

    // <<<<<<<<<<<<<<<<<<<<< first sennd fbi ten save in  >>>>>>>>>>>>>>>>>>>>>


    public function storeScheduler(Request $request)
    {
        $data = $request->validate([
            'business_id' => ['required', 'integer', 'exists:businesses,id'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'user_id' => ['nullable', 'integer'],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'order_stage' => ['nullable', 'in:draft,submitted'],
            'order_discount' => ['nullable', 'numeric', 'min:0'],
            'paid' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $data['order_stage'] = 'submitted';
        $data['is_fbr_enabled'] = true;
        $userId = isset($data['user_id']) ? (int) $data['user_id'] : (int) (auth()->id() ?? 0);

        // ✅ Date validation: cannot be future, cannot be older than 7 days
        $orderDate = Carbon::createFromFormat('Y-m-d', $data['order_date'])->startOfDay();
        $today = Carbon::today();

        if ($orderDate->gt($today)) {
            $this->logFailedOrder($data, $userId, 'future_date', 'Order date is in the future. Today: ' . $today->toDateString() . ', Order date: ' . $orderDate->toDateString());

            return response()->json([
                'error' => 'This order is in future date.',
                'order_date' => $orderDate->toDateString(),
                'today' => $today->toDateString(),
            ], 422);
        }

        if ($orderDate->lt($today->copy()->subDays(40))) {
            $this->logFailedOrder($data, $userId, 'past_date', 'Order date is more than 40 days old. Today: ' . $today->toDateString() . ', Order date: ' . $orderDate->toDateString());

            return response()->json([
                'error' => 'Order date is more than 40 days old.',
                'order_date' => $orderDate->toDateString(),
                'today' => $today->toDateString(),
                'oldest_allowed' => $today->copy()->subDays(40)->toDateString(),
            ], 422);
        }

        $customer = Customer::where('business_id', $data['business_id'])->findOrFail($data['customer_id']);

        $orderTotal = 0;

        foreach ($data['items'] as $item) {
            $product = Product::where('business_id', $data['business_id'])->findOrFail($item['product_id']);

            $qty = (float) $item['qty'];
            $price = (float) $item['price'];

            $calc = $this->calculator->calculate($product, $qty, $price, $customer->customer_tax_type);

            $orderTotal += $calc['total'];
        }

        $orderTotal -= (float) ($data['order_discount'] ?? 0);
        $orderTotal = round($orderTotal, 2);

        // ✅ Amount > 40000 check with logging
        if ($orderTotal > 40000) {
            $this->logFailedOrder($data, $userId, 'amount_limit', 'Total amount is greater than 40000: ' . $orderTotal);

            return response()->json([
                'error' => 'Total amount is greater than 40000, please check this or make it from Pakkhata.',
                'order_total' => $orderTotal,
            ], 422);
        }

        // ✅ Paid > total check with logging
        $paid = (float) ($data['paid'] ?? 0);
        if ($paid > $orderTotal) {
            $this->logFailedOrder($data, $userId, 'paid_exceeds_total', 'Paid amount (' . $paid . ') is greater than order total (' . $orderTotal . ')');

            return response()->json([
                'error' => 'Paid amount cannot be greater than the order total.',
                'paid' => $paid,
                'order_total' => $orderTotal,
            ], 422);
        }

        try {
            $result = $this->orders->create($data, $userId);
        } catch (InsufficientStockException $e) {
            $this->logFailedOrder($data, $userId, 'insufficient_stock', $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (FbrRejectedException $e) {
            Log::info($e);
            OrderLog::create([
                'user_id' => $userId,
                'business_id' => $data['business_id'],
                'request_payload' => $e->payload,
                'response' => $e->fbrResponse,
                'status_code' => 422,
                'error_code' => $e->fbrCode,
                'error_message' => $e->getMessage(),
                'success' => false,
            ]);
            return response()->json([
                'error' => $e->getMessage(),
                'error_code' => $e->fbrCode,
                'fbr_api_response' => $e->fbrResponse,
            ], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Customer or business not found'], 404);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return response()->json(['error' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['error' => 'Something went wrong'], 500);
        }

        return response()->json([
            'message' => 'Order completed successfully',
            'order' => $result['order'],
            'fbr_invoice_no' => $result['fbr']['invoice_number'] ?? null,
            'fbr_api_response' => $result['fbr']['raw'] ?? null,
        ], 201);
    }

    /**
     * Log a failed order attempt into order_logs.
     */
    private function logFailedOrder(array $data, int $userId, string $errorCode, string $errorMessage, int $statusCode = 422): void
    {
        OrderLog::create([
            'user_id' => $userId,
            'business_id' => $data['business_id'] ?? null,
            'order_id' => null,
            'request_payload' => $data,
            'response' => null,
            'status_code' => $statusCode,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'success' => false,
        ]);
    }

    // public function store(Request $request)
    // {
    //     $data = $request->validate([
    //         'customer_id' => ['required', 'integer', 'exists:customers,id'],
    //         'order_discount' => ['nullable', 'numeric', 'min:0'],
    //         'paid' => ['nullable', 'numeric', 'min:0'],
    //         'check_duplicate' => ['nullable', 'boolean'],

    //         'items' => ['required', 'array', 'min:1'],
    //         'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
    //         'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
    //         'items.*.purchase_item_id' => ['nullable', 'integer', 'exists:purchase_items,id'],
    //         'items.*.price_override' => ['nullable', 'numeric', 'min:0'],
    //         'items.*.product_variation_id' => ['nullable', 'integer', 'exists:product_variations,id'],
    //         // optional, only if the API client needs them
    //         'items.*.packing_id' => ['nullable', 'integer'],
    //         'items.*.qty_unit_id' => ['nullable', 'integer', 'required_with:items.*.packing_id'],
    //         'items.*.accessories' => ['nullable', 'array'],
    //     ]);

    //     $business = $request->attributes->get('business');
    //     if (!$business) {
    //         return response()->json(['error' => 'No business selected'], 422);
    //     }

    //     /* ===== duplicate check (no order created) ===== */
    //     if ($request->boolean('check_duplicate')) {
    //         $products = Product::where('business_id', $business->id)->whereIn('id', collect($data['items'])->pluck('product_id'))
    //             ->get()->keyBy('id');

    //         $carts = collect($data['items'])->map(function ($i) use ($products) {
    //             $o = new \stdClass();
    //             $o->product = $products[$i['product_id']] ?? null;
    //             $o->quantity = $i['quantity'];
    //             $o->purchase_item_id = $i['purchase_item_id'] ?? null;
    //             $o->price_override = $i['price_override'] ?? null;
    //             return $o;
    //         });

    //         if ($carts->contains(fn($c) => is_null($c->product))) {
    //             return response()->json(['error' => 'One or more products not found'], 422);
    //         }

    //         $dup = $this->duplicateOrderService->findDuplicate($data['customer_id'], $business->id, $carts);

    //         return response()->json($dup
    //             ? ['duplicate' => true, 'message' => 'Same order already exists. Do you want to create it again?']
    //             : ['duplicate' => false]);
    //     }

    //     /* ===== create order via shared service ===== */
    //     $payload = [
    //         'business_id' => $business->id,
    //         'customer_id' => $data['customer_id'],
    //         'order_stage' => 'submitted',  // FBR enabled: sent to FBR, then submitted. Disabled: submitted directly.
    //         'order_discount' => $data['order_discount'] ?? 0,
    //         'paid' => $data['paid'] ?? 0,
    //         'items' => collect($data['items'])->map(fn($i) => [
    //             'product_id' => $i['product_id'],
    //             'qty' => $i['quantity'],
    //             'price' => $i['price_override'] ?? null,
    //             'purchase_item_id' => $i['purchase_item_id'] ?? null,
    //             'product_variation_id' => $i['product_variation_id'] ?? null,
    //             'packing_id' => $i['packing_id'] ?? null,
    //             'qty_unit_id' => $i['qty_unit_id'] ?? null,
    //             'accessories' => $i['accessories'] ?? [],
    //         ])->all(),
    //     ];

    //     try {
    //         $result = $this->orders->create($payload, auth()->id());
    //     } catch (InsufficientStockException $e) {
    //         return response()->json([
    //             'error' => "Insufficient stock for product: {$e->getMessage()}",
    //         ], 422);
    //     } catch (FbrRejectedException $e) {
    //         // empty fbrResponse means FBR never answered (timeout / connection error)
    //         $fbrUnreachable = empty($e->fbrResponse);

    //         return response()->json([
    //             'error' => $e->getMessage(),
    //             'error_code' => $e->fbrCode,
    //             'error_message' => $e->fbrResponse['Message'] ?? null,
    //             'fbr_api_response' => $e->fbrResponse ?: null,
    //         ], $fbrUnreachable ? 502 : 422);
    //     }

    //     $order = $result['order'];
    //     $fbr = $result['fbr'];   // null when FBR is disabled

    //     return response()->json([
    //         'message' => $fbr ? 'Order completed successfully!' : 'Order completed successfully (FBR Not Integrated)',
    //         'fbr_enabled' => (bool) $order->fbr_integration_enabled,
    //         'order' => $order,
    //         'fbr_payload_sent' => $fbr['payload'] ?? null,
    //         'fbr_api_response' => $fbr['raw'] ?? null,
    //     ], 200);
    // }

    public function store(Request $request)
    {
        Log::info('MOBILE ORDER RAW', [
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'user_id' => auth()->id(),
            'business_id_attr' => optional($request->attributes->get('business'))->id,
            'headers' => [
                'content-type' => $request->header('Content-Type'),
                'x-business-id' => $request->header('X-Business-Id'),
                'user-agent' => $request->header('User-Agent'),
            ],
            'body' => $request->all(),
        ]);


        try {
            // mobile "price" bhejta hai -> usay price_override bana do
            if (is_array($request->input('items'))) {
                $items = collect($request->input('items'))->map(function ($i) {
                    if (is_array($i) && !isset($i['price_override']) && isset($i['price'])) {
                        $i['price_override'] = $i['price'];
                    }
                    return $i;
                })->all();

                $request->merge(['items' => $items]);
            }
            $data = $request->validate([
                'customer_id' => ['required', 'integer', 'exists:customers,id'],
                'order_date' => ['nullable', 'date_format:Y-m-d'],
                'order_discount' => ['nullable', 'numeric', 'min:0'],
                'paid' => ['nullable', 'numeric', 'min:0'],
                'check_duplicate' => ['nullable', 'boolean'],

                'items' => ['required', 'array', 'min:1'],
                'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
                'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
                'items.*.purchase_item_id' => ['nullable', 'integer', 'exists:purchase_items,id'],
                'items.*.price_override' => ['nullable', 'numeric', 'min:0'],
                'items.*.price' => ['nullable', 'numeric', 'min:0'],
                'items.*.product_variation_id' => ['nullable', 'integer', 'exists:product_variations,id'],
                'items.*.packing_id' => ['nullable', 'integer'],
                'items.*.qty_unit_id' => ['nullable', 'integer', 'required_with:items.*.packing_id'],
                'items.*.accessories' => ['nullable', 'array'],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::warning('Mobile order validation failed', [
                'errors' => $e->errors(),
                'input' => $request->all(),
            ]);
            throw $e;
        }

        $business = $request->attributes->get('business');
        if (!$business) {
            return response()->json(['error' => 'No business selected'], 422);
        }

        // customer isi business ka hona chahiye
        $customerExists = Customer::where('business_id', $business->id)
            ->where('id', $data['customer_id'])
            ->exists();

        if (!$customerExists) {
            return response()->json(['error' => 'Customer not found for this business.'], 422);
        }

        /* ===== duplicate check (no order created) ===== */
        if ($request->boolean('check_duplicate')) {
            $products = Product::where('business_id', $business->id)
                ->whereIn('id', collect($data['items'])->pluck('product_id'))
                ->get()->keyBy('id');

            $carts = collect($data['items'])->map(function ($i) use ($products) {
                $o = new \stdClass();
                $o->product = $products[$i['product_id']] ?? null;
                $o->quantity = $i['quantity'];
                $o->purchase_item_id = $i['purchase_item_id'] ?? null;
                $o->price_override = $i['price_override'] ?? null;
                return $o;
            });

            if ($carts->contains(fn($c) => is_null($c->product))) {
                return response()->json(['error' => 'One or more products not found'], 422);
            }

            $dup = $this->duplicateOrderService->findDuplicate($data['customer_id'], $business->id, $carts);

            return response()->json($dup
                ? ['duplicate' => true, 'message' => 'Same order already exists. Do you want to create it again?']
                : ['duplicate' => false]);
        }

        /* ===== create order via shared service ===== */
        $payload = [
            'business_id' => $business->id,
            'customer_id' => $data['customer_id'],
            'order_date' => $data['order_date'] ?? now()->toDateString(),
            'order_stage' => 'submitted',
            'order_discount' => $data['order_discount'] ?? 0,
            'paid' => $data['paid'] ?? 0,
            'items' => collect($data['items'])->map(fn($i) => [
                'product_id' => $i['product_id'],
                'qty' => $i['quantity'],
                'price' => $i['price_override'] ?? null,
                'purchase_item_id' => $i['purchase_item_id'] ?? null,
                'product_variation_id' => $i['product_variation_id'] ?? null,
                'packing_id' => $i['packing_id'] ?? null,
                'qty_unit_id' => $i['qty_unit_id'] ?? null,
                'accessories' => $i['accessories'] ?? [],
            ])->all(),
        ];

        // asli request bhi log karein (app price_override bhej raha hai ya nahi)
        Log::info('Mobile order request received', ['raw_request' => $request->all()]);

        try {
            $result = $this->orders->create($payload, (int) auth()->id());
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => "Insufficient stock for product: {$e->getMessage()}",
            ], 422);
        } catch (FbrRejectedException $e) {
            Log::warning('Mobile order FBR rejected', [
                'message' => $e->getMessage(),
                'code' => $e->fbrCode,
                'fbr_response' => $e->fbrResponse,
                'fbr_payload_sent' => $e->payload ?? null,   // FBR ko jo asal payload gaya
                'payload' => $payload,
            ]);

            // empty fbrResponse means FBR never answered (timeout / connection error)
            $fbrUnreachable = empty($e->fbrResponse);

            return response()->json([
                'error' => $e->getMessage(),
                'error_code' => $e->fbrCode,
                'error_message' => $e->fbrResponse['Message'] ?? $e->fbrResponse['Response'] ?? null,
                'fbr_api_response' => $e->fbrResponse ?: null,
            ], $fbrUnreachable ? 502 : 422);
        } catch (\Throwable $e) {
            Log::error('Mobile order failed', [
                'message' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
                'payload' => $payload,
            ]);
            report($e);

            return response()->json(['error' => 'Something went wrong'], 500);
        }

        $order = $result['order'];
        $fbr = $result['fbr'];   // null when FBR is disabled

        return response()->json([
            'message' => $fbr ? 'Order completed successfully!' : 'Order completed successfully (FBR Not Integrated)',
            'fbr_enabled' => (bool) $order->fbr_integration_enabled,
            'order' => $order,
            'fbr_payload_sent' => $fbr['payload'] ?? null,
            'fbr_api_response' => $fbr['raw'] ?? null,
        ], 200);
    }


    public function storeDigital(Request $request)
    {
        $businessId = $request->attributes->get('business')?->id;

        if (!$businessId) {
            return response()->json(['error' => 'No business selected'], 422);
        }

        session(['business_id' => $businessId]);

        // Keep old API clients working: no date means today, no stage means submit to FBR
        $request->mergeIfMissing([
            'orderDate' => now()->format('Y-m-d'),
            'order_stage' => 'submitted',
        ]);

        $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'order_discount' => ['nullable', 'numeric', 'min:0'],
            'paid' => ['nullable', 'numeric', 'min:0'],
            'orderDate' => ['required', 'date_format:Y-m-d'],
            'order_stage' => ['required', 'in:draft,submitted'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.purchase_item_id' => ['nullable', 'integer', 'exists:purchase_items,id'],
            'items.*.price_override' => ['nullable', 'numeric', 'min:0'],

            // optional, same features as the web cart
            'items.*.product_variation_id' => ['nullable', 'integer'],
            'items.*.packing_id' => ['nullable', 'integer'],
            'items.*.qty_unit_id' => ['nullable', 'integer', 'required_with:items.*.packing_id'],
            'items.*.entered_unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.custom_fields' => ['nullable', 'array'],
        ]);

        $invoiceData = $this->validateCustomInvoiceNumber($request);

        $qtyVal = \App\Models\quantity_validation::where('business_id', $businessId)->first();
        $isStockEnforced = $qtyVal && $qtyVal->product_quantity_validation === 'disabled';

        $customer = Customer::find($request->customer_id);

        /* ================= BUILD CART-LIKE OBJECTS ================= */
        $items = collect($request->items);

        $products = Product::whereIn('id', $items->pluck('product_id'))->get()->keyBy('id');
        $purchaseItems = PurchaseItem::whereIn('id', $items->pluck('purchase_item_id')->filter())->get()->keyBy('id');
        $variations = (new PosCart)->variation()->getRelated()->newQuery()
            ->with('values')
            ->whereIn('id', $items->pluck('product_variation_id')->filter())
            ->get()
            ->keyBy('id');

        $carts = $items->values()->map(function ($item, $index) use ($products, $purchaseItems, $variations) {
            $variationId = $item['product_variation_id'] ?? null;
            $purchaseItemId = $item['purchase_item_id'] ?? null;

            return (object) [
                'id' => $index + 1,
                'product_id' => (int) $item['product_id'],
                'product' => $products->get($item['product_id']),
                'quantity' => (float) $item['quantity'],
                'entered_qty' => (float) $item['quantity'], // in the packing unit, if packing_id is sent
                'packing_id' => $item['packing_id'] ?? null,
                'qty_unit_id' => $item['qty_unit_id'] ?? null,
                'entered_unit_price' => $item['entered_unit_price'] ?? null,
                'price_override' => $item['price_override'] ?? null,
                'purchase_item_id' => $purchaseItemId,
                'purchaseItem' => $purchaseItemId ? $purchaseItems->get($purchaseItemId) : null,
                'product_variation_id' => $variationId,
                'variation' => $variationId ? $variations->get($variationId) : null,
                'custom_fields' => $item['custom_fields'] ?? [],
            ];
        });

        foreach ($carts as $cart) {
            if (!$cart->product) {
                return response()->json(['error' => 'One or more products not found'], 422);
            }
            if ($cart->purchaseItem && (int) $cart->purchaseItem->product_id !== $cart->product_id) {
                return response()->json(['error' => "Batch does not belong to product: {$cart->product->name}"], 422);
            }
            if ($cart->product_variation_id && !$cart->variation) {
                return response()->json(['error' => "Variation not found for product: {$cart->product->name}"], 422);
            }
        }

        /* ================= DUPLICATE CHECK ================= */
        if ($request->check_duplicate) {
            $duplicate = Order::where('customer_id', $request->customer_id)->where('business_id', $businessId)
                ->whereHas('products', fn($q) => $q->whereIn('product_id', $carts->pluck('product_id')))->exists();

            return response()->json($duplicate
                ? ['duplicate' => true, 'message' => 'Same order already exists. Do you want to create it again?']
                : ['duplicate' => false]);
        }

        $userId = auth()->id();

        // $businessId is passed in case your service accepts it (PHP ignores it otherwise)
        $invoiceEnvironment = FbrTokenService::getURLEnvironment($businessId);
        $isFbrEnabled = FbrTokenService::isIntegrationEnabled($businessId);

        /* ================= ORDER TRANSACTION ================= */
        DB::beginTransaction();

        try {
            $counter = BusinessCounter::lockForUpdate()->firstOrCreate(
                ['business_id' => $businessId],
                ['last_invoice_number' => 0]
            );
            $counter->increment('last_invoice_number');

            $order = Order::create([
                'customer_id' => $request->customer_id,
                'user_id' => $userId,
                'business_id' => $businessId,
                'invoice_number' => $counter->last_invoice_number,
                'note' => $request->note,
                'order_date' => $request->orderDate,
                'custom_invoice_number' => $invoiceData['custom_invoice_number'] ?? null,
                'po_number' => $request->po_number,
                'invoice_environment' => $invoiceEnvironment,
                'fbr_integration_enabled' => $isFbrEnabled,
                'order_stage' => 'draft',
            ]);

            $totalAmount = 0;
            $totalSaleTax = 0;
            $totalFurtherTax = 0;
            $totalCustomerTax = 0;
            $orderDiscount = $request->order_discount ?? 0;

            foreach ($carts as $cart) {
                $product = $cart->product;
                $factor = 1.0;
                $packingId = $qtyUnitId = null;
                $basePrice = $cart->price_override ?? $cart->variation?->price ?? $product->discounted_price;

                if ($cart->packing_id) {
                    UomConverter::assertPackingMatchesProduct((int) $cart->packing_id, $product);
                    $entered = $cart->entered_qty;
                    $converted = UomConverter::toBase((int) $cart->packing_id, (int) $cart->qty_unit_id, $entered, $product->id);
                    $factor = $converted['factor'];
                    $qty = $converted['total_base'];
                    $packingId = (int) $cart->packing_id;
                    $qtyUnitId = (int) $cart->qty_unit_id;
                    $unitPrice = $cart->entered_unit_price ?? ($basePrice * $factor);
                } else {
                    $entered = $qty = $cart->quantity;
                    $unitPrice = $basePrice;
                }

                $tax = $this->calculateItemTax($product, $customer, $unitPrice, $entered, $qty);
                $finalTotal = round($tax['lineTotal'] + $tax['salesTax'] + $tax['furtherTax'], 2);

                $customerTaxRate = match ($customer->customer_tax_type) {
                    'retailer' => 0.005,
                    'distributor' => 0.01,
                    default => 0,
                };
                $customerTax = round($finalTotal * $customerTaxRate, 2);

                $totalAmount += $finalTotal;
                $totalSaleTax += $tax['salesTax'];
                $totalFurtherTax += $tax['furtherTax'];
                $totalCustomerTax += $customerTax;

                try {
                    $allocations = $this->stockService->consume(
                        $product,
                        $qty,
                        $isStockEnforced,
                        $cart->purchase_item_id,
                        $cart->product_variation_id
                    );
                } catch (InsufficientStockException $e) {
                    DB::rollBack();
                    return response()->json(['error' => "Insufficient stock for product: {$product->name}"], 422);
                }

                $customFields = $cart->custom_fields;
                $customFields['batch_allocations'] = $allocations;

                $order->products()->create([
                    'quantity' => $qty,
                    'entered_qty' => $entered,
                    'unit_price' => $unitPrice,
                    'packing_id' => $packingId,
                    'qty_unit_id' => $qtyUnitId,
                    'base_qty_factor' => $factor,
                    'hsCode' => $product->hsCode,
                    'uom' => $product->uom,
                    'price' => UomConverter::priceToBase($unitPrice, $factor),
                    'purchase_price' => $this->calculateWeightedCost(
                        $allocations,
                        (float) ($cart->purchaseItem?->purchase_price ?? $product->purchase_price)
                    ),
                    'sub_total' => round($unitPrice * $entered, 2),
                    'discount' => round(($product->price * $factor - $unitPrice) * $entered, 2),
                    'tax_rate' => $tax['rateText'],
                    'sale_tax' => $tax['salesTax'],
                    'customer_tax' => $customerTax,
                    'further_tax' => $tax['furtherTax'],
                    'total' => $finalTotal,
                    'custom_fields' => $customFields,
                    'product_id' => $product->id,
                    'product_variation_id' => $cart->product_variation_id,
                    'purchase_item_id' => $allocations[0]['purchase_item_id'] ?? $cart->purchase_item_id,
                    'is_accessory' => false,
                ]);
            }

            $total = round($totalAmount - $orderDiscount, 2);
            $paid = $request->paid ?? 0;

            if ($paid > $total) {
                DB::rollBack();
                return response()->json([
                    'error' => 'Paid amount cannot be greater than the order total.',
                    'total' => $total,
                    'paid' => $paid,
                ], 422);
            }
            $due = round($total - $paid, 2);

            $order->update([
                'sub_total' => $totalAmount,
                'discount' => $orderDiscount,
                'total_sale_tax' => round($totalSaleTax, 2),
                'total_customer_tax' => round($totalCustomerTax, 2),
                'total_further_tax' => round($totalFurtherTax, 2),
                'paid' => $paid,
                'paid_with_advance_tax' => $paid,
                'total' => $total,
                'total_with_advance_tax' => round($total + $totalCustomerTax, 2),
                'due' => $due,
                'due_with_advance_tax' => round($due + $totalCustomerTax, 2),
                'status' => $due <= 0,
                'type' => 'digital_invoice',
            ]);

            /* ================= DRAFT OR FBR DISABLED ================= */
            if ($request->order_stage === 'draft' || !$isFbrEnabled) {
                $order->update(['order_stage' => $request->order_stage]);
                DB::commit();

                return response()->json([
                    'message' => $request->order_stage === 'draft'
                        ? 'Order saved as draft'
                        : 'Order completed successfully (FBR Not Integrated)',
                    'order' => $order,
                ], 200);
            }

            /* ================= FBR VALIDATE ================= */
            $fbrPayload = $this->buildFbrPayload(
                $order,
                $customer,
                Business::find($businessId),
                $this->buildFbrItems($carts, $customer),
                $request
            );

            $validation = $this->submitFbrValidation($order, $userId, $businessId, $fbrPayload);

            if (isset($validation['error'])) {
                return $validation['error']; // helper has already rolled back
            }

            if ($validation['statusCode'] != '00') {
                DB::rollBack();

                // e.g. an invalid token returns a "fault" object instead of validationResponse
                $errorMessage = $validation['errorMessage'] ?? data_get($validation['responseJson'], 'fault.message')
                    ?? 'Unrecognised response from FBR';

                OrderLog::create([
                    'user_id' => $userId,
                    'business_id' => $businessId,
                    'request_payload' => $fbrPayload,
                    'response' => $validation['body'],
                    'status_code' => $validation['statusCode'],
                    'error_code' => $validation['errorCode'],
                    'error_message' => $errorMessage,
                    'success' => 0,
                ]);

                return response()->json([
                    'error' => 'FBR validation failed',
                    'error_code' => $validation['errorCode'],
                    'error_message' => $errorMessage,
                    'fbr_api_response' => $validation['responseJson'],
                ], 422);
            }

            DB::commit();
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }

        /* ================= FBR POST (order is already saved) ================= */
        $post = $this->submitFbrPost(
            $order,
            $userId,
            $businessId,
            $fbrPayload,
            $validation['token'],
            $validation['tokenUrlEnd'],
            $validation['responseJson']
        );

        if (isset($post['error'])) {
            return $post['error'];
        }

        $order->update([
            'fbr_invoice_no' => $post['fbr_invoice_number'],
            'order_stage' => 'submitted',
        ]);

        return response()->json([
            'message' => 'Order completed successfully!',
            'fbr_payload_sent' => $fbrPayload,
            'fbr_api_response' => $validation['responseJson'],
            'order' => $order,
        ], 200);
    }


    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

}