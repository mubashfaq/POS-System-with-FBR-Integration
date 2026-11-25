<?php

namespace Tests\Seeders;

use App\Models\Business;
use App\Models\CartSetting;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DuskPosTestSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'dusk-pos@example.test'],
            [
                'name' => 'Dusk POS Test User',
                'password' => Hash::make('dusk-test-password'),
                'username' => 'dusk-pos-test-user',
            ]
        );

        $business = Business::firstOrCreate(
            ['business_name' => 'Dusk POS Test Business'],
            [
                'business_type' => 'digital',
                'industry' => 'Testing',
                'country' => 'Pakistan',
                'city' => 'Karachi',
                'enable_batch' => false,
            ]
        );

        $user->businesses()->syncWithoutDetaching([$business->id]);

        Customer::firstOrCreate(
            ['phone' => '0000000001'],
            [
                'business_id' => $business->id,
                'name' => 'Dusk POS Test Customer',
                'is_registered' => 'Registered',
                'ntn_cnic' => '1234567890123',
                'province' => 'Sindh',
                'address' => 'GitHub Actions test data',
            ]
        );

        DB::table('quantity_validations')->updateOrInsert(
            ['business_id' => $business->id],
            ['product_quantity_validation' => 'enabled', 'updated_at' => now(), 'created_at' => now()]
        );

        CartSetting::firstOrCreate(['business_id' => $business->id]);

        $product = Product::firstOrCreate(
            ['sku' => 'DUSK-CART-TEST-001'],
            [
                'business_id' => $business->id,
                'name' => 'Dusk Cart Test Product',
                'slug' => 'dusk-cart-test-product',
                'price' => 10,
                'purchase_price' => 5,
                'discount' => 0,
                'discount_type' => 'fixed',
                'quantity' => 10,
                'has_variations' => false,
                'status' => true,
                'hsCode' => '12345678',
                'hs_description' => 'Dusk test product',
                'rate_of_tax' => '0%',
                'salesTaxWithheldAtSource' => 0,
                'sale_type' => 'Standard',
                'uom' => 'Numbers, pieces, units',
            ]
        );

        $supplier = Supplier::firstOrCreate(
            ['phone' => '0000000002'],
            [
                'business_id' => $business->id,
                'name' => 'Dusk POS Test Supplier',
                'address' => 'GitHub Actions test data',
            ]
        );

        $purchase = Purchase::create([
            'business_id' => $business->id,
            'supplier_id' => $supplier->id,
            'user_id' => $user->id,
            'sub_total' => 50,
            'tax' => 0,
            'discount_value' => 0,
            'discount_type' => 'fixed',
            'shipping' => 0,
            'grand_total' => 50,
            'status' => 1,
            'date' => now(),
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'purchase_price' => 5,
            'price' => 10,
            'quantity' => 10,
            'remaining_qty' => 10,
        ]);
    }
}
