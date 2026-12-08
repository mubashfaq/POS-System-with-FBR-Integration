<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\Concerns\CreatesTestDatabase;
use App\Models\Business;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Services\StockReconciliationService;
use App\Http\Controllers\Backend\Product\PurchaseController;
use ReflectionMethod;

class PurchaseAndStockRuleTest extends TestCase
{
    use CreatesTestDatabase;

    protected Business $business;
    protected PurchaseController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestDatabase();

        $this->business = $this->createBusiness();
        $this->controller = app(PurchaseController::class);
    }

    /**
     * Helper to invoke private addPurchaseLine on PurchaseController
     */
    protected function invokeAddPurchaseLine(Purchase $purchase, array $line, int $businessId): void
    {
        $method = new ReflectionMethod(PurchaseController::class, 'addPurchaseLine');
        $method->setAccessible(true);
        $method->invoke($this->controller, $purchase, $line, $businessId);
    }

    public function test_packed_product_blocks_stock_addition_when_active_stock_remaining()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');

        $packing = $this->createPacking('Pack A', [
            ['level' => 1, 'unit' => $box],
            ['level' => 2, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Packed Biscuit',
            'quantity' => 10,
            'default_packing_id' => $packing->id,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $box, 'contains_qty' => 12, 'base_qty' => 12],
            ['level' => 2, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        // Existing batch with remaining stock > 0
        $this->createBatch($product, 10, 50, 80);

        $newPurchase = Purchase::create([
            'business_id' => $this->business->id,
            'supplier_id' => null,
            'sub_total' => 500,
            'grand_total' => 500,
        ]);

        $line = [
            'id' => $product->id,
            'qty' => 20,
            'purchase_price' => 50,
            'price' => 80,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("has packaging and already has active stock remaining. You must finish existing stock before adding more stock to this product, or create a new product.");

        $this->invokeAddPurchaseLine($newPurchase, $line, $this->business->id);
    }

    public function test_packed_product_allows_stock_addition_when_stock_is_zero()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');

        $packing = $this->createPacking('Pack B', [
            ['level' => 1, 'unit' => $box],
            ['level' => 2, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Packed Biscuit Zero',
            'quantity' => 0,
            'default_packing_id' => $packing->id,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $box, 'contains_qty' => 12, 'base_qty' => 12],
            ['level' => 2, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        // Prior batch is completely exhausted (remaining_qty = 0)
        $priorBatch = $this->createBatch($product, 50, 40, 60);
        $priorBatch->update(['remaining_qty' => 0]);

        $newPurchase = Purchase::create([
            'business_id' => $this->business->id,
            'supplier_id' => null,
            'sub_total' => 600,
            'grand_total' => 600,
        ]);

        $line = [
            'id' => $product->id,
            'qty' => 30,
            'purchase_price' => 45,
            'price' => 65,
        ];

        // Should NOT throw exception
        $this->invokeAddPurchaseLine($newPurchase, $line, $this->business->id);

        $newItem = PurchaseItem::where('purchase_id', $newPurchase->id)->latest('id')->first();
        $this->assertNotNull($newItem);
        $this->assertEquals(30.0, (float) $newItem->quantity);
        $this->assertEquals(30.0, (float) $newItem->remaining_qty);
    }

    public function test_unpacked_product_allows_stock_addition_regardless_of_existing_stock()
    {
        $product = $this->createProduct([
            'name' => 'Loose Sugar',
            'quantity' => 100,
            'default_packing_id' => null,
        ]);

        // Prior batch has remaining stock
        $this->createBatch($product, 100, 80, 100);

        $newPurchase = Purchase::create([
            'business_id' => $this->business->id,
            'supplier_id' => null,
            'sub_total' => 1000,
            'grand_total' => 1000,
        ]);

        $line = [
            'id' => $product->id,
            'qty' => 50,
            'purchase_price' => 85,
            'price' => 110,
        ];

        // Adding stock to unpacked product succeeds even with active stock
        $this->invokeAddPurchaseLine($newPurchase, $line, $this->business->id);

        $this->assertCount(2, PurchaseItem::where('product_id', $product->id)->get());
    }

    public function test_negative_stock_reconciliation_clears_negative_batches_on_new_purchase()
    {
        $product = $this->createProduct([
            'name' => 'Oversold Item',
            'quantity' => 0,
        ]);

        // An earlier batch went into negative stock due to overselling (-8 units)
        $negativeBatch = PurchaseItem::create([
            'product_id' => $product->id,
            'quantity' => 10,
            'remaining_qty' => -8,
            'purchase_price' => 50,
            'price' => 70,
        ]);

        $purchase = Purchase::create([
            'business_id' => $this->business->id,
            'sub_total' => 1000,
            'grand_total' => 1000,
        ]);

        // New purchase brings 20 units
        $newBatch = PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => 20,
            'remaining_qty' => 20,
            'purchase_price' => 52,
            'price' => 70,
        ]);

        // Trigger reconciliation
        StockReconciliationService::reconcileNewBatch($newBatch);

        $negativeBatch->refresh();
        $newBatch->refresh();

        // Negative batch should be offset to 0
        $this->assertEquals(0.0, (float) $negativeBatch->remaining_qty);

        // New batch should be reduced by 8 (20 - 8 = 12)
        $this->assertEquals(12.0, (float) $newBatch->remaining_qty);
    }
}
