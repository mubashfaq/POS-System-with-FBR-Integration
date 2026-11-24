<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\Concerns\CreatesTestDatabase;
use App\Models\Business;
use App\Models\Category;
use App\Models\Import;
use App\Models\ImportExpense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Http\Controllers\Backend\ImportController;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;

class ImportWorkflowTest extends TestCase
{
    use CreatesTestDatabase;

    protected Business $business;
    protected ImportController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestDatabase();

        $this->business = $this->createBusiness();
        $this->controller = app(ImportController::class);
    }

    protected function invokeCalculateLandedCosts(float $globalExpense, $categoryPool, array $items): array
    {
        $method = new ReflectionMethod(ImportController::class, 'calculateLandedCosts');
        $method->setAccessible(true);
        return $method->invoke($this->controller, $globalExpense, $categoryPool, $items);
    }

    protected function invokeCreatePurchaseFromImport(Import $import, array $rows, int $businessId): void
    {
        $method = new ReflectionMethod(ImportController::class, 'createPurchaseFromImport');
        $method->setAccessible(true);
        $method->invoke($this->controller, $import, $rows, $businessId);
    }

    protected function invokeDeleteImportPurchase(Import $import): void
    {
        $method = new ReflectionMethod(ImportController::class, 'deleteImportPurchase');
        $method->setAccessible(true);
        $method->invoke($this->controller, $import);
    }

    public function test_landed_cost_calculation_allocates_global_and_category_expenses()
    {
        // Global Expense = 300 (e.g. freight 200 + fta 100)
        $globalExpense = 300.0;

        // Category 1 pool = 100, Category 2 pool = 0
        $categoryPool = collect([
            '1' => 100.0,
            '2' => 0.0,
        ]);

        $items = [
            'prod_a' => [
                'category_id' => 1,
                'base_qty' => 100.0,
                'purchase_price' => 10.0,
            ],
            'prod_b' => [
                'category_id' => 2,
                'base_qty' => 50.0,
                'purchase_price' => 20.0,
            ],
        ];

        // Total base qty = 150
        // Global per pc = 300 / 150 = 2.0
        // Prod A: Cat 1 per pc = 100 / 100 = 1.0 => Cost = 10 + 2.0 + 1.0 = 13.0
        // Prod B: Cat 2 per pc = 0 / 50 = 0.0 => Cost = 20 + 2.0 + 0.0 = 22.0
        $costs = $this->invokeCalculateLandedCosts($globalExpense, $categoryPool, $items);

        $this->assertEquals(13.0, (float) $costs['prod_a']['cost_price']);
        $this->assertEquals(2.0, (float) $costs['prod_a']['global_per_pc']);
        $this->assertEquals(1.0, (float) $costs['prod_a']['cat_per_pc']);

        $this->assertEquals(22.0, (float) $costs['prod_b']['cost_price']);
        $this->assertEquals(2.0, (float) $costs['prod_b']['global_per_pc']);
        $this->assertEquals(0.0, (float) $costs['prod_b']['cat_per_pc']);
    }

    public function test_import_creates_purchase_items_with_converted_base_qty_and_landed_cost()
    {
        $cat = Category::create(['business_id' => $this->business->id, 'name' => 'Imported Goods']);
        $piece = $this->createUnit('Piece');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Ctn Pack', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Imported Ceramic Cups',
            'category_id' => $cat->id,
            'price' => 150,
            'quantity' => 0,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $cartoon, 'contains_qty' => 24, 'base_qty' => 24],
            ['level' => 2, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        $import = Import::create([
            'business_id' => $this->business->id,
            'import_number' => 'IMP-1001',
            'freight_expense' => 120, // 120 global expense across 120 pieces = 1.0 per piece
        ]);

        // 5 cartons * 24 = 120 pieces. Price per pc = 50. Total pieces = 120.
        // Expected landed cost = 50 + (120 / 120) = 51.0 per piece
        $rows = [
            [
                'product_id' => $product->id,
                'packing_id' => $packing->id,
                'qty_unit_id' => $cartoon->id,
                'pcs_per_carton' => 24,
                'ctn_qty' => 5,
                'total_pcs' => 120,
                'price_pc' => 50,
            ]
        ];

        $this->invokeCreatePurchaseFromImport($import, $rows, $this->business->id);

        $import->refresh();
        $this->assertNotNull($import->purchase_id);

        $purchase = Purchase::find($import->purchase_id);
        $this->assertNotNull($purchase);

        $item = $purchase->items()->first();
        $this->assertNotNull($item);
        $this->assertEquals(120.0, (float) $item->quantity);
        $this->assertEquals(120.0, (float) $item->remaining_qty);
        $this->assertEquals(51.0, (float) $item->purchase_price);
    }

    public function test_import_update_blocks_reducing_quantity_below_sold_quantity()
    {
        $cat = Category::create(['business_id' => $this->business->id, 'name' => 'Electronics']);
        $product = $this->createProduct([
            'name' => 'USB Cable',
            'category_id' => $cat->id,
            'price' => 200,
            'quantity' => 0,
        ]);

        $import = Import::create([
            'business_id' => $this->business->id,
            'import_number' => 'IMP-1002',
        ]);

        // Initial import of 100 pieces
        $rows = [
            [
                'product_id' => $product->id,
                'total_pcs' => 100,
                'price_pc' => 100,
            ]
        ];

        $this->invokeCreatePurchaseFromImport($import, $rows, $this->business->id);
        $import->refresh();

        $purchase = Purchase::find($import->purchase_id);
        $item = $purchase->items()->first();

        // Simulate sale of 40 pieces (remaining drops to 60)
        $item->update(['remaining_qty' => 60]);

        // Try updating import to only 30 total pieces (less than 40 sold)
        $updatedRows = [
            [
                'product_id' => $product->id,
                'total_pcs' => 30,
                'price_pc' => 100,
            ]
        ];

        $this->expectException(ValidationException::class);

        try {
            $this->invokeCreatePurchaseFromImport($import, $updatedRows, $this->business->id);
        } catch (ValidationException $e) {
            $messages = $e->validator->errors()->all();
            $this->assertStringContainsString('cannot be less than the quantity already sold', $messages[0]);
            throw $e;
        }
    }

    public function test_deleting_import_purchase_blocked_if_items_already_sold()
    {
        $product = $this->createProduct(['name' => 'Protected Item', 'quantity' => 0]);
        $import = Import::create([
            'business_id' => $this->business->id,
            'import_number' => 'IMP-1003',
        ]);

        $rows = [
            [
                'product_id' => $product->id,
                'total_pcs' => 50,
                'price_pc' => 80,
            ]
        ];

        $this->invokeCreatePurchaseFromImport($import, $rows, $this->business->id);
        $import->refresh();

        $purchase = Purchase::find($import->purchase_id);
        $item = $purchase->items()->first();

        // Simulate 10 units sold
        $item->update(['remaining_qty' => 40]);

        $this->expectException(ValidationException::class);

        try {
            $this->invokeDeleteImportPurchase($import);
        } catch (ValidationException $e) {
            $messages = $e->validator->errors()->all();
            $this->assertStringContainsString('Cannot remove the linked purchase — some items have already been sold', $messages[0]);
            throw $e;
        }
    }
}
