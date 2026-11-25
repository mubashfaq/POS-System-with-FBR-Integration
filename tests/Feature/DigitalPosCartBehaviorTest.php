<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DigitalPosCartBehaviorTest extends TestCase
{
    /** Ensure Laravel's compiled-view directory exists before the app boots. */
    public function createApplication(): Application
    {
        $storagePath = dirname(__DIR__, 2) . '/storage/testing';
        foreach (['framework/cache/data', 'framework/views', 'framework/sessions', 'logs'] as $directory) {
            $path = $storagePath . '/' . $directory;
            if (!is_dir($path)) {
                mkdir($path, 0777, true);
            }
        }

        $app = require __DIR__ . '/../../bootstrap/app.php';
        $app->useStoragePath($storagePath);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge();

        Schema::create('products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('sku')->nullable();
            $table->decimal('price', 15, 4)->default(0);
            $table->decimal('discount', 15, 4)->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal('quantity', 14, 4)->default(0);
            $table->boolean('has_variations')->default(false);
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('default_packing_id')->nullable();
            $table->string('rate_of_tax')->nullable();
            $table->string('sale_type')->nullable();
            $table->string('pos_sale_tax')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('quantity_validations', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('product_quantity_validation')->default('enabled');
            $table->timestamps();
        });

        Schema::create('pos_carts', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variation_id')->nullable();
            $table->unsignedBigInteger('purchase_item_id')->nullable();
            $table->unsignedBigInteger('packing_id')->nullable();
            $table->unsignedBigInteger('qty_unit_id')->nullable();
            $table->decimal('entered_qty', 14, 4)->nullable();
            $table->decimal('entered_unit_price', 15, 4)->nullable();
            $table->decimal('quantity', 14, 4)->default(1);
            $table->decimal('further_tax', 15, 4)->default(0);
            $table->decimal('row_total', 15, 4)->default(0);
            $table->unsignedBigInteger('parent_cart_id')->nullable();
            $table->decimal('accessory_default_qty', 14, 4)->nullable();
            $table->decimal('price_override', 15, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->decimal('remaining_qty', 14, 4)->default(0);
        });

        Schema::create('product_accessories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('accessory_product_id');
            $table->decimal('quantity', 14, 4)->default(1);
            $table->timestamps();
        });
    }

    public function test_digital_pos_merges_repeated_product_additions_into_one_row(): void
    {
        $this->createCartSettingsAndProduct();
        $product = Product::firstOrFail();
        $endpoint = $this->cartEndpointUsedBy('PosDigital.jsx');
        $this->assertSame('/admin/cart', $endpoint);
        $this->withoutMiddleware();

        $this->withSession(['business_id' => 1, 'registration_status' => 'registered']);
        $firstAdd = $this->postJson($endpoint, ['id' => $product->id]);
        $secondAdd = $this->postJson($endpoint, ['id' => $product->id]);

        $firstAdd->assertCreated();
        $secondAdd->assertCreated();
        $this->assertSame(1, DB::table('pos_carts')->where('product_id', $product->id)->count());
        $this->assertEquals(2, (float) DB::table('pos_carts')->where('product_id', $product->id)->value('quantity'));
    }

    public function test_new_digital_pos_keeps_repeated_product_additions_in_separate_rows(): void
    {
        $this->createCartSettingsAndProduct();
        $product = Product::firstOrFail();
        $endpoint = $this->cartEndpointUsedBy('PosDigitalNew.jsx');
        $this->assertSame('/admin/cartNewDigital', $endpoint);
        $this->withoutMiddleware();

        $this->withSession(['business_id' => 1, 'registration_status' => 'registered']);
        $this->postJson($endpoint, ['id' => $product->id])->assertCreated();
        $this->postJson($endpoint, ['id' => $product->id])->assertCreated();

        $cartRows = DB::table('pos_carts')->where('product_id', $product->id)->orderBy('id')->get();

        $this->assertCount(2, $cartRows);
        $this->assertEquals([1.0, 1.0], $cartRows->map(fn ($row) => (float) $row->quantity)->all());
    }

    private function cartEndpointUsedBy(string $component): string
    {
        $source = File::get(resource_path('js/components/' . $component));

        $this->assertMatchesRegularExpression(
            '/\.post\(\s*[\'\"](\/admin\/cart[^\'\"]*)[\'\"]/',
            $source,
            "Could not find the cart POST endpoint in {$component}."
        );

        preg_match('/\.post\(\s*[\'\"](\/admin\/cart[^\'\"]*)[\'\"]/', $source, $matches);

        return $matches[1];
    }

    private function createCartSettingsAndProduct(): void
    {
        DB::table('quantity_validations')->insert([
            'business_id' => 1,
            'product_quantity_validation' => 'enabled',
        ]);

        Product::create([
            'business_id' => 1,
            'name' => 'Digital POS regression product',
            'price' => 12.50,
            'quantity' => 10,
            'status' => 1,
        ]);
    }
}
