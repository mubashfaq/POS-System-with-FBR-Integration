<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Business;
use App\Models\BusinessCounter;
use App\Models\Customer;
use App\Models\Packing;
use App\Models\PackingLevel;
use App\Models\Product;
use App\Models\ProductPackingLevel;
use App\Models\ProductVariation;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\quantity_validation;

trait CreatesTestDatabase
{
    protected function setUpTestDatabase(): void
    {
        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge();

        $this->createAllTestTables();

        DB::table('fbr_tokens')->insert([
            'business_id' => 1,
            'pos_sandbox_token' => 'dummy-pos-sandbox',
            'pos_production_token' => 'dummy-pos-prod',
            'digital_sandbox_token' => 'dummy-dig-sandbox',
            'digital_production_token' => 'dummy-dig-prod',
            'fbr_integration' => 'disabled',
            'environment' => 0,
            'POSID_sandbox' => 'POS123',
            'POSID_production' => 'POS123',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function createAllTestTables(): void
    {
        Schema::create('businesses', function ($table) {
            $table->id();
            $table->string('business_name')->default('Test Business');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('business_type')->default('pos');
            $table->boolean('enable_batch')->default(true);
            $table->boolean('is_show_import')->default(true);
            $table->timestamps();
        });

        // Order's creating hook looks up the current subscription to attribute
        // each invoice. Keep the minimal schema that hook needs in this custom
        // in-memory database (which does not run Laravel migrations).
        Schema::create('subscriptions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->string('status')->default('active');
            $table->timestamp('current_period_end')->nullable();
        });

        Schema::create('business_counters', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('last_invoice_number')->default(0);
            $table->unsignedBigInteger('last_import_number')->default(0);
            $table->timestamps();
        });

        Schema::create('units', function ($table) {
            $table->id();
            $table->string('title');
            $table->string('short_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('packings', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('name');
            $table->unsignedBigInteger('base_unit_id');
            $table->unsignedTinyInteger('levels_count')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('packing_levels', function ($table) {
            $table->id();
            $table->unsignedBigInteger('packing_id');
            $table->unsignedTinyInteger('level');
            $table->unsignedBigInteger('unit_id');
            $table->timestamps();
        });

        Schema::create('product_packing_levels', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('packing_id');
            $table->unsignedBigInteger('unit_id');
            $table->unsignedTinyInteger('level');
            $table->decimal('contains_qty', 14, 4)->nullable();
            $table->decimal('base_qty', 14, 4)->default(1);
            $table->timestamps();
        });

        Schema::create('products', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('sku')->nullable();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('default_packing_id')->nullable();
            $table->decimal('price', 15, 4)->default(0);
            $table->decimal('purchase_price', 15, 4)->default(0);
            $table->decimal('discounted_price', 15, 4)->default(0);
            $table->decimal('discount', 15, 4)->default(0);
            $table->string('discount_type')->nullable();
            $table->decimal('quantity', 14, 4)->default(0);
            $table->string('pos_sale_tax')->nullable();
            $table->string('rate_of_tax')->nullable();
            $table->string('sale_type')->nullable();
            $table->string('hsCode')->nullable();
            $table->string('uom')->nullable();
            $table->string('image')->nullable();
            $table->text('description')->nullable();
            $table->boolean('has_variations')->default(false);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('product_variations', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('sku')->nullable();
            $table->string('label')->nullable();
            $table->decimal('price', 15, 4)->default(0);
            $table->decimal('purchase_price', 15, 4)->default(0);
            $table->decimal('quantity', 14, 4)->default(0);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('purchases', function ($table) {
            $table->id();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->decimal('sub_total', 15, 4)->default(0);
            $table->decimal('tax', 15, 4)->default(0);
            $table->decimal('discount_value', 15, 4)->default(0);
            $table->decimal('shipping', 15, 4)->default(0);
            $table->decimal('grand_total', 15, 4)->default(0);
            $table->date('date')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('purchase_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variation_id')->nullable();
            $table->decimal('quantity', 14, 4);
            $table->decimal('remaining_qty', 14, 4);
            $table->decimal('purchase_price', 15, 4);
            $table->decimal('price', 15, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('invoice_number')->default(1);
            $table->string('order_stage')->default('draft');
            $table->boolean('is_cancelled')->default(false);
            $table->decimal('sub_total', 15, 4)->default(0);
            $table->decimal('discount', 15, 4)->default(0);
            $table->decimal('total', 15, 4)->default(0);
            $table->decimal('paid', 15, 4)->default(0);
            $table->decimal('due', 15, 4)->default(0);
            $table->decimal('total_sale_tax', 15, 4)->default(0);
            $table->decimal('total_customer_tax', 15, 4)->default(0);
            $table->decimal('total_further_tax', 15, 4)->default(0);
            $table->decimal('total_with_advance_tax', 15, 4)->default(0);
            $table->decimal('paid_with_advance_tax', 15, 4)->default(0);
            $table->decimal('due_with_advance_tax', 15, 4)->default(0);
            $table->boolean('status')->default(true);
            $table->string('type')->default('pos_invoice');
            $table->string('POSID')->nullable();
            $table->string('invoice_environment')->nullable();
            $table->boolean('fbr_integration_enabled')->default(false);
            $table->string('fbr_invoice_no')->nullable();
            $table->string('api_status')->nullable();
            $table->string('api_message')->nullable();
            $table->date('date')->nullable();
            $table->date('order_date')->nullable();
            $table->timestamps();
        });

        Schema::create('order_products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variation_id')->nullable();
            $table->unsignedBigInteger('purchase_item_id')->nullable();
            $table->unsignedBigInteger('parent_order_product_id')->nullable();
            $table->decimal('quantity', 14, 4);
            $table->decimal('entered_qty', 14, 4)->nullable();
            $table->decimal('unit_price', 15, 4)->nullable();
            $table->unsignedBigInteger('packing_id')->nullable();
            $table->unsignedBigInteger('qty_unit_id')->nullable();
            $table->decimal('base_qty_factor', 14, 4)->nullable();
            $table->decimal('price', 15, 4);
            $table->decimal('purchase_price', 15, 4);
            $table->decimal('sub_total', 15, 4);
            $table->decimal('discount', 15, 4)->default(0);
            $table->string('tax_rate')->nullable();
            $table->decimal('sale_tax', 15, 4)->default(0);
            $table->decimal('customer_tax', 15, 4)->default(0);
            $table->decimal('further_tax', 15, 4)->default(0);
            $table->decimal('total', 15, 4);
            $table->boolean('is_accessory')->default(false);
            $table->text('custom_fields')->nullable();
            $table->string('hsCode')->nullable();
            $table->string('uom')->nullable();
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

        Schema::create('customers', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('name')->default('Walk-in Customer');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('customer_tax_type')->default('registered');
            $table->string('sale_tax_number')->nullable();
            $table->string('ntn_cnic')->nullable();
            $table->string('province')->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('name')->default('Main Supplier');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('name')->default('General');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('brands', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('name')->default('General');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('quantity_validations', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->string('product_quantity_validation')->default('enabled');
            $table->timestamps();
        });

        Schema::create('fbr_tokens', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->string('pos_sandbox_token')->nullable();
            $table->string('pos_production_token')->nullable();
            $table->string('digital_sandbox_token')->nullable();
            $table->string('digital_production_token')->nullable();
            $table->string('fbr_integration')->default('disabled');
            $table->tinyInteger('environment')->default(0);
            $table->string('POSID_sandbox')->nullable()->default('POS123');
            $table->string('POSID_production')->nullable()->default('POS123');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('product_accessories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('accessory_product_id');
            $table->decimal('quantity', 14, 4)->default(1);
            $table->timestamps();
        });

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name')->default('Admin');
            $table->string('email')->default('admin@example.com');
            $table->unsignedBigInteger('business_id')->default(1);
            $table->timestamps();
        });

        Schema::create('imports', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->default(1);
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->string('import_number')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->date('p_date')->nullable();
            $table->date('clear_date')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->decimal('ex_rate', 15, 4)->default(1);
            $table->decimal('inv_amount', 15, 4)->default(0);
            $table->decimal('inv_amount_pkr', 15, 4)->default(0);
            $table->unsignedBigInteger('godown_id')->nullable();
            $table->decimal('freight_expense', 15, 4)->default(0);
            $table->decimal('fta_expense', 15, 4)->default(0);
            $table->decimal('fitting_expense', 15, 4)->default(0);
            $table->decimal('co_expense', 15, 4)->default(0);
            $table->decimal('other_expense', 15, 4)->default(0);
            $table->decimal('total_expense', 15, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('import_products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('import_id')->default(1);
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variation_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('packing_id')->nullable();
            $table->unsignedBigInteger('qty_unit_id')->nullable();
            $table->decimal('base_qty_factor', 14, 4)->default(1);
            $table->decimal('ctn_qty', 14, 4)->default(0);
            $table->decimal('pcs_per_carton', 14, 4)->default(1);
            $table->decimal('total_pcs', 14, 4)->default(0);
            $table->decimal('price_pc', 15, 4)->default(0);
            $table->decimal('purchase_price', 15, 4)->default(0);
            $table->decimal('final_cost_per_piece', 15, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('import_expenses', function ($table) {
            $table->id();
            $table->unsignedBigInteger('import_id');
            $table->unsignedBigInteger('category_id');
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    protected function createBusiness(array $overrides = []): Business
    {
        return Business::create(array_merge([
            'business_name' => 'Main POS Store',
            'business_type' => 'pos',
            'enable_batch' => true,
        ], $overrides));
    }

    protected function createCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'business_id' => 1,
            'name' => 'Test Customer',
            'customer_tax_type' => 'registered',
        ], $overrides));
    }

    protected function createUnit(string $title, string $shortName = ''): Unit
    {
        return Unit::create([
            'title' => $title,
            'short_name' => $shortName ?: strtolower(substr($title, 0, 3)),
            'is_active' => true,
        ]);
    }

    protected function createProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Sample Product',
            'business_id' => 1,
            'price' => 100,
            'purchase_price' => 80,
            'discounted_price' => 100,
            'quantity' => 0,
            'status' => 1,
        ], $overrides));
    }

    /**
     * Create packing hierarchy template with units.
     * $levels = [ ['level' => 1, 'unit' => $cartoonUnit], ['level' => 2, 'unit' => $boxUnit], ['level' => 3, 'unit' => $pieceUnit] ]
     */
    protected function createPacking(string $name, array $levels): Packing
    {
        $lastLevel = end($levels);
        $baseUnit = $lastLevel['unit'];

        $packing = Packing::create([
            'business_id' => 1,
            'name' => $name,
            'base_unit_id' => $baseUnit->id,
            'levels_count' => count($levels),
            'is_active' => true,
        ]);

        foreach ($levels as $idx => $lvl) {
            PackingLevel::create([
                'packing_id' => $packing->id,
                'level' => $lvl['level'] ?? ($idx + 1),
                'unit_id' => $lvl['unit']->id,
            ]);
        }

        return $packing;
    }

    /**
     * Attach packaging levels to a product with contains_qty and base_qty.
     * $levels = [ ['level' => 1, 'unit' => $cartoon, 'contains_qty' => 4, 'base_qty' => 24], ... ]
     */
    protected function attachPackagingToProduct(Product $product, Packing $packing, array $levels): Product
    {
        $product->update([
            'default_packing_id' => $packing->id,
            'unit_id' => $packing->base_unit_id,
        ]);

        $product->packingLevels()->delete();

        foreach ($levels as $idx => $lvl) {
            ProductPackingLevel::create([
                'product_id' => $product->id,
                'packing_id' => $packing->id,
                'unit_id' => $lvl['unit']->id,
                'level' => $lvl['level'] ?? ($idx + 1),
                'contains_qty' => $lvl['contains_qty'] ?? null,
                'base_qty' => $lvl['base_qty'] ?? 1,
            ]);
        }

        return $product->refresh();
    }

    protected function createBatch(Product $product, float $qty, float $purchasePrice = 80, float $price = 100, ?int $variationId = null, ?int $purchaseId = null): PurchaseItem
    {
        return PurchaseItem::create([
            'purchase_id' => $purchaseId,
            'product_id' => $product->id,
            'product_variation_id' => $variationId,
            'quantity' => $qty,
            'remaining_qty' => $qty,
            'purchase_price' => $purchasePrice,
            'price' => $price,
        ]);
    }
}
