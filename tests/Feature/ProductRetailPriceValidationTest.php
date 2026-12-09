<?php

namespace Tests\Feature;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ProductRetailPriceValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge();

        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('business_type')->nullable();
        });
    }

    public function test_retail_price_is_required_for_third_schedule_goods_on_create_and_update(): void
    {
        foreach ([StoreProductRequest::class, UpdateProductRequest::class] as $requestClass) {
            foreach ([
                ['sale_type' => '3rd Schedule Goods', 'retail_price' => null, 'valid' => false],
                ['sale_type' => '3rd Schedule Goods', 'retail_price' => '100', 'valid' => true],
                ['sale_type' => 'Regular Goods', 'retail_price' => null, 'valid' => true],
                ['sale_type' => ' 3RD SCHEDULE GOODS ', 'retail_price' => null, 'valid' => false],
            ] as $case) {
                $request = $requestClass::create('/', 'POST', ['sale_type' => $case['sale_type']]);
                $retailPriceRules = $request->rules()['fixed_notified_value_or_retail_price'];

                $validator = Validator::make(
                    ['fixed_notified_value_or_retail_price' => $case['retail_price']],
                    ['fixed_notified_value_or_retail_price' => $retailPriceRules]
                );

                $this->assertSame(
                    $case['valid'],
                    $validator->passes(),
                    $requestClass . ' validation failed for sale type ' . $case['sale_type']
                );
            }
        }
    }
}
