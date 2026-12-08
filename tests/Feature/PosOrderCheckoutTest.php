<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\Concerns\CreatesTestDatabase;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\PurchaseItem;
use App\Models\quantity_validation;
use App\Models\User;
use App\Services\Pos\PosOrderService;
use App\Services\Pos\FifoStockService;

class PosOrderCheckoutTest extends TestCase
{
    use CreatesTestDatabase;

    protected PosOrderService $orderService;
    protected Business $business;
    protected Customer $registeredCustomer;
    protected Customer $unregisteredCustomer;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestDatabase();

        $this->business = $this->createBusiness();
        $this->registeredCustomer = $this->createCustomer([
            'name' => 'Registered Buyer',
            'customer_tax_type' => 'registered',
        ]);
        $this->unregisteredCustomer = $this->createCustomer([
            'name' => 'Unregistered Buyer',
            'customer_tax_type' => 'unregistered',
        ]);

        $this->user = User::create(['name' => 'Seller', 'email' => 'seller@test.com', 'business_id' => $this->business->id]);

        quantity_validation::create([
            'business_id' => $this->business->id,
            'product_quantity_validation' => 'enabled',
        ]);

        $this->orderService = app(PosOrderService::class);
    }

    public function test_checkout_simple_product_deducts_stock_via_fifo()
    {
        $piece = $this->createUnit('Piece');
        $product = $this->createProduct([
            'name' => 'Wheat Bag',
            'unit_id' => $piece->id,
            'price' => 500,
            'discounted_price' => 500,
            'quantity' => 100,
        ]);

        // Batch 1 has 10 units
        $batch1 = $this->createBatch($product, 10, 400, 500);
        // Batch 2 has 20 units
        $batch2 = $this->createBatch($product, 20, 420, 500);

        // Buy 15 units -> Batch 1 should be completely consumed (remaining = 0), Batch 2 has 15 remaining
        $orderData = [
            'business_id' => $this->business->id,
            'customer_id' => $this->registeredCustomer->id,
            'order_stage' => 'submitted',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 15,
                    'price' => 500,
                ]
            ]
        ];

        $result = $this->orderService->create($orderData, $this->user->id);
        $order = $result['order'];

        $this->assertNotNull($order);
        $this->assertEquals(7500.0, (float) $order->sub_total); // 15 * 500

        $batch1->refresh();
        $batch2->refresh();

        $this->assertEquals(0.0, (float) $batch1->remaining_qty);
        $this->assertEquals(15.0, (float) $batch2->remaining_qty);
    }

    public function test_checkout_with_packaging_records_correct_entered_qty_and_quantity_text()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Soap Pack', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $box],
            ['level' => 3, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Luxury Soap',
            'price' => 50,
            'discounted_price' => 50,
            'quantity' => 240,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $cartoon, 'contains_qty' => 4, 'base_qty' => 24],
            ['level' => 2, 'unit' => $box, 'contains_qty' => 6, 'base_qty' => 6],
            ['level' => 3, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        $batch = $this->createBatch($product, 240, 30, 50);

        // Buy 2 Cartoons (2 * 24 = 48 pieces base)
        $orderData = [
            'business_id' => $this->business->id,
            'customer_id' => $this->registeredCustomer->id,
            'order_stage' => 'submitted',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 2,
                    'packing_id' => $packing->id,
                    'qty_unit_id' => $cartoon->id,
                    'price' => 1200, // Price per cartoon (50 * 24)
                ]
            ]
        ];

        $result = $this->orderService->create($orderData, $this->user->id);
        $order = $result['order'];

        $line = $order->products()->first();
        $this->assertEquals(2.0, (float) $line->entered_qty);
        $this->assertEquals(48.0, (float) $line->quantity); // Base qty
        $this->assertEquals(24.0, (float) $line->base_qty_factor);
        $this->assertEquals('2 Cartoon', $line->quantity_text);
        $this->assertEquals('1 Cartoon = 24 Piece', $line->packing_description);
        $this->assertEquals(2400.0, (float) $line->sub_total);

        $batch->refresh();
        $this->assertEquals(192.0, (float) $batch->remaining_qty); // 240 - 48 = 192
    }

    public function test_fixed_tax_per_unit_scales_with_base_quantity_for_packed_items()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');

        $packing = $this->createPacking('Candy Box', [
            ['level' => 1, 'unit' => $box],
            ['level' => 2, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Mint Candy',
            'price' => 10,
            'discounted_price' => 10,
            'quantity' => 100,
            'pos_sale_tax' => 'Rs. 2 per unit', // Fixed Rs. 2 per base piece
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $box, 'contains_qty' => 10, 'base_qty' => 10],
            ['level' => 2, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        $this->createBatch($product, 100, 5, 10);

        // Buy 2 Boxes (2 * 10 = 20 base pieces). Price per box = 100.
        // Subtotal = 2 * 100 = 200.
        // Tax = Rs. 2 * 20 base pieces = 40.
        // Total = 240.
        $orderData = [
            'business_id' => $this->business->id,
            'customer_id' => $this->registeredCustomer->id,
            'order_stage' => 'submitted',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 2,
                    'packing_id' => $packing->id,
                    'qty_unit_id' => $box->id,
                    'price' => 100,
                ]
            ]
        ];

        $result = $this->orderService->create($orderData, $this->user->id);
        $order = $result['order'];
        $line = $order->products()->first();

        $this->assertEquals(200.0, (float) $line->sub_total);
        $this->assertEquals(40.0, (float) $line->sale_tax);
        $this->assertEquals(240.0, (float) $line->total);
    }

    public function test_cancel_order_restores_exact_allocated_stock_batches()
    {
        $product = $this->createProduct(['name' => 'Restorable Item', 'quantity' => 50, 'price' => 100]);
        $batch1 = $this->createBatch($product, 10, 80, 100);
        $batch2 = $this->createBatch($product, 20, 80, 100);

        // Buy 15 units (consumes all 10 of batch 1, and 5 of batch 2)
        $orderData = [
            'business_id' => $this->business->id,
            'customer_id' => $this->registeredCustomer->id,
            'order_stage' => 'submitted',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 15,
                    'price' => 100,
                ]
            ]
        ];

        $result = $this->orderService->create($orderData, $this->user->id);
        $order = $result['order'];

        $batch1->refresh();
        $batch2->refresh();
        $this->assertEquals(0.0, (float) $batch1->remaining_qty);
        $this->assertEquals(15.0, (float) $batch2->remaining_qty);

        // Cancel order via FifoStockService::restore
        $fifo = new FifoStockService();
        $fifo->restore($order);
        $order->update(['is_cancelled' => true]);

        $batch1->refresh();
        $batch2->refresh();

        // Exact quantities restored!
        $this->assertEquals(10.0, (float) $batch1->remaining_qty);
        $this->assertEquals(20.0, (float) $batch2->remaining_qty);
        $this->assertTrue((bool) $order->is_cancelled);
    }
}
