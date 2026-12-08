<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\Concerns\CreatesTestDatabase;
use App\Models\Business;
use App\Models\Packing;
use App\Models\PackingLevel;
use App\Models\Product;
use App\Models\ProductPackingLevel;
use App\Http\Controllers\Backend\Product\ProductController;
use App\Http\Resources\ProductResource;
use ReflectionMethod;

class ProductAndPackingHierarchyTest extends TestCase
{
    use CreatesTestDatabase;

    protected Business $business;
    protected ProductController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestDatabase();

        $this->business = $this->createBusiness();
        $this->controller = app(ProductController::class);
    }

    protected function invokeSyncProductPackingLevels(Product $product, ?array $submittedLevels): void
    {
        $method = new ReflectionMethod(ProductController::class, 'syncProductPackingLevels');
        $method->setAccessible(true);
        $method->invoke($this->controller, $product, $submittedLevels);
    }

    public function test_packing_template_stores_abstract_levels_without_quantities()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Drink Pack', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $box],
            ['level' => 3, 'unit' => $piece],
        ]);

        $this->assertCount(3, $packing->levels);
        $this->assertEquals($piece->id, $packing->base_unit_id);

        $levels = $packing->levels()->orderBy('level')->get();
        $this->assertEquals(1, $levels[0]->level);
        $this->assertEquals($cartoon->id, $levels[0]->unit_id);
        $this->assertEquals(2, $levels[1]->level);
        $this->assertEquals($box->id, $levels[1]->unit_id);
        $this->assertEquals(3, $levels[2]->level);
        $this->assertEquals($piece->id, $levels[2]->unit_id);
    }

    public function test_sync_product_packing_levels_sets_product_base_unit_and_creates_product_levels()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Soap Template', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $box],
            ['level' => 3, 'unit' => $piece],
        ]);

        // Product initially has no unit_id set or different unit
        $product = $this->createProduct([
            'name' => 'Rose Soap',
            'unit_id' => null,
            'default_packing_id' => $packing->id,
        ]);

        $submittedLevels = [
            ['unit_id' => $cartoon->id, 'level' => 1, 'contains_qty' => 4],
            ['unit_id' => $box->id, 'level' => 2, 'contains_qty' => 6],
            ['unit_id' => $piece->id, 'level' => 3, 'contains_qty' => 1],
        ];

        $this->invokeSyncProductPackingLevels($product, $submittedLevels);

        $product->refresh();
        // Base unit of product should now be synchronized to Piece ($packing->base_unit_id)
        $this->assertEquals($piece->id, $product->unit_id);

        $savedLevels = ProductPackingLevel::where('product_id', $product->id)->orderBy('level')->get();
        $this->assertCount(3, $savedLevels);

        // Cartoon: contains 4 boxes, base_qty = 4 * 6 = 24
        $this->assertEquals(4.0, (float) $savedLevels[0]->contains_qty);
        $this->assertEquals(24.0, (float) $savedLevels[0]->base_qty);

        // Box: contains 6 pieces, base_qty = 6
        $this->assertEquals(6.0, (float) $savedLevels[1]->contains_qty);
        $this->assertEquals(6.0, (float) $savedLevels[1]->base_qty);

        // Piece: contains 1 piece, base_qty = 1
        $this->assertEquals(1.0, (float) $savedLevels[2]->contains_qty);
        $this->assertEquals(1.0, (float) $savedLevels[2]->base_qty);
    }

    public function test_product_resource_dynamically_calculates_prices_for_each_packaging_level()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Beverage Pack', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $box],
            ['level' => 3, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Energy Drink',
            'price' => 50,
            'discount_type' => 'fixed',
            'discount' => 10, // discounted_price = 50 - 10 = 40
            'quantity' => 120,
            'unit_id' => $piece->id,
            'default_packing_id' => $packing->id,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $cartoon, 'contains_qty' => 4, 'base_qty' => 24],
            ['level' => 2, 'unit' => $box, 'contains_qty' => 6, 'base_qty' => 6],
            ['level' => 3, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        $this->createBatch($product, 250, 15, 20);

        $product->load('packingLevels.unit', 'unit');

        $resource = (new ProductResource($product))->toArray(request());

        $this->assertArrayHasKey('packing_levels', $resource);
        $levels = $resource['packing_levels'];
        $this->assertCount(3, $levels);

        // Cartoon: base_qty 24 * 40 = 960
        $this->assertEquals($cartoon->id, $levels[0]['unit_id']);
        $this->assertEquals(24.0, (float) $levels[0]['base_qty']);
        $this->assertEquals(960.0, (float) $levels[0]['price']);
        $this->assertEquals(960.0, (float) $levels[0]['suggested_price']);

        // Box: base_qty 6 * 40 = 240
        $this->assertEquals($box->id, $levels[1]['unit_id']);
        $this->assertEquals(6.0, (float) $levels[1]['base_qty']);
        $this->assertEquals(240.0, (float) $levels[1]['price']);
        $this->assertEquals(240.0, (float) $levels[1]['suggested_price']);

        // Piece: base_qty 1 * 40 = 40
        $this->assertEquals($piece->id, $levels[2]['unit_id']);
        $this->assertEquals(1.0, (float) $levels[2]['base_qty']);
        $this->assertEquals(40.0, (float) $levels[2]['price']);
        $this->assertEquals(40.0, (float) $levels[2]['suggested_price']);
    }

    public function test_product_resource_formats_composite_stock_display_breakdown()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Snack Pack', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $box],
            ['level' => 3, 'unit' => $piece],
        ]);

        // 250 pieces total:
        // 250 / 24 = 10 Cartoons (240 pieces, 10 pieces remaining)
        // 10 / 6 = 1 Box (6 pieces, 4 pieces remaining)
        // 4 Pieces remaining
        // Expected text: "250 Piece (10 Cartoon 1 Box 4 Piece)"
        $product = $this->createProduct([
            'name' => 'Potato Chips',
            'price' => 20,
            'quantity' => 250,
            'unit_id' => $piece->id,
            'default_packing_id' => $packing->id,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $cartoon, 'contains_qty' => 4, 'base_qty' => 24],
            ['level' => 2, 'unit' => $box, 'contains_qty' => 6, 'base_qty' => 6],
            ['level' => 3, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        $this->createBatch($product, 250, 15, 20);

        $product->load('packingLevels.unit', 'unit');

        $resource = (new ProductResource($product))->toArray(request());

        $this->assertEquals('250 Piece (10 Cartoon 1 Box 4 Piece)', $resource['stock_display']);
    }
}
