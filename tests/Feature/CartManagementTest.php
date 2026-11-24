<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\Concerns\CreatesTestDatabase;
use App\Models\PosCart;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\PurchaseItem;
use App\Models\quantity_validation;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Support\Facades\Auth;

class CartManagementTest extends TestCase
{
    use CreatesTestDatabase;

    protected CartService $cartService;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestDatabase();

        $this->cartService = new CartService();
        $this->user = User::create(['name' => 'Cashier', 'email' => 'cashier@test.com', 'business_id' => 1]);
        Auth::login($this->user);
        session(['business_id' => 1, 'customer_is_registered' => 'Registered']);

        quantity_validation::create([
            'business_id' => 1,
            'product_quantity_validation' => 'enabled',
        ]);
    }
//  new digital cart tests needed
    public function test_adding_simple_product_to_cart_creates_cart_item_and_calculates_total()
    {
        $piece = $this->createUnit('Piece');
        $product = $this->createProduct([
            'name' => 'Soap',
            'unit_id' => $piece->id,
            'price' => 100,
            'discounted_price' => 100,
            'quantity' => 50,
        ]);

        $cart = $this->cartService->addToCart($product->id, 1, 'Registered');

        $this->assertInstanceOf(PosCart::class, $cart);
        $this->assertEquals($product->id, $cart->product_id);
        $this->assertEquals(1.0, (float) $cart->quantity);
        $this->assertEquals(100.0, (float) $cart->row_total);
    }

    public function test_adding_packed_product_with_specific_unit_multiplies_price_and_base_qty()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Biscuit Pack', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $box],
            ['level' => 3, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Oreo',
            'price' => 50,
            'discounted_price' => 50,
            'quantity' => 100,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $cartoon, 'contains_qty' => 4, 'base_qty' => 24],
            ['level' => 2, 'unit' => $box, 'contains_qty' => 6, 'base_qty' => 6],
            ['level' => 3, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        // Add 1 Cartoon (contains 24 pieces, price = 50 * 24 = 1200)
        $cartCartoon = $this->cartService->addToCart(
            $product->id,
            1,
            'Registered',
            null, // purchaseItemId
            null, // parentCartId
            null, // overrideQty
            false, // skipStockCheck
            null, // variationId
            $cartoon->id // qtyUnitId
        );

        $this->assertEquals($packing->id, $cartCartoon->packing_id);
        $this->assertEquals($cartoon->id, $cartCartoon->qty_unit_id);
        $this->assertEquals(1.0, (float) $cartCartoon->entered_qty);
        $this->assertEquals(24.0, (float) $cartCartoon->quantity);
        $this->assertEquals(1200.0, (float) $cartCartoon->entered_unit_price);
        $this->assertEquals(1200.0, (float) $cartCartoon->row_total);
    }

    public function test_set_unit_recalculates_entered_price_and_base_quantity()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');
        $cartoon = $this->createUnit('Cartoon');

        $packing = $this->createPacking('Drink Pack', [
            ['level' => 1, 'unit' => $cartoon],
            ['level' => 2, 'unit' => $box],
            ['level' => 3, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Juice Bottle',
            'price' => 20,
            'discounted_price' => 20,
            'quantity' => 200,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $cartoon, 'contains_qty' => 4, 'base_qty' => 24],
            ['level' => 2, 'unit' => $box, 'contains_qty' => 6, 'base_qty' => 6],
            ['level' => 3, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        // Initially in cart as Piece
        $cart = $this->cartService->addToCart($product->id, 1, 'Registered', null, null, null, false, null, $piece->id);
        $this->assertEquals(1.0, (float) $cart->quantity);
        $this->assertEquals(20.0, (float) $cart->entered_unit_price);

        // Switch to Box (factor 6 -> price 120, base qty 6)
        $this->cartService->setUnit($cart->id, $box->id, 'Registered', 1);
        $cart->refresh();

        $this->assertEquals($box->id, $cart->qty_unit_id);
        $this->assertEquals(6.0, (float) $cart->quantity);
        $this->assertEquals(120.0, (float) $cart->entered_unit_price);

        // Switch to Cartoon (factor 24 -> price 480, base qty 24)
        $this->cartService->setUnit($cart->id, $cartoon->id, 'Registered', 1);
        $cart->refresh();

        $this->assertEquals($cartoon->id, $cart->qty_unit_id);
        $this->assertEquals(24.0, (float) $cart->quantity);
        $this->assertEquals(480.0, (float) $cart->entered_unit_price);
    }

    public function test_increment_and_decrement_cart_quantity_updates_both_entered_and_base_quantities()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');

        $packing = $this->createPacking('Box Pack', [
            ['level' => 1, 'unit' => $box],
            ['level' => 2, 'unit' => $piece],
        ]);

        $product = $this->createProduct([
            'name' => 'Candies',
            'price' => 10,
            'discounted_price' => 10,
            'quantity' => 200,
        ]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $box, 'contains_qty' => 10, 'base_qty' => 10],
            ['level' => 2, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        // 1 Box in cart
        $cart = $this->cartService->addToCart($product->id, 1, 'Registered', null, null, null, false, null, $box->id);
        $this->assertEquals(1.0, (float) $cart->entered_qty);
        $this->assertEquals(10.0, (float) $cart->quantity);

        // Increment to 2 Boxes
        $this->cartService->increment($cart->id, 1);
        $cart->refresh();
        $this->assertEquals(2.0, (float) $cart->entered_qty);
        $this->assertEquals(20.0, (float) $cart->quantity);
        $this->assertEquals(200.0, (float) $cart->row_total);

        // Increment to 3 Boxes
        $this->cartService->increment($cart->id, 1);
        $cart->refresh();
        $this->assertEquals(3.0, (float) $cart->entered_qty);
        $this->assertEquals(30.0, (float) $cart->quantity);
        $this->assertEquals(300.0, (float) $cart->row_total);

        // Decrement back to 2 Boxes
        $this->cartService->decrement($cart->id);
        $cart->refresh();
        $this->assertEquals(2.0, (float) $cart->entered_qty);
        $this->assertEquals(20.0, (float) $cart->quantity);
        $this->assertEquals(200.0, (float) $cart->row_total);
    }

    public function test_updating_custom_quantity_updates_base_quantity_proportionally()
    {
        $piece = $this->createUnit('Piece');
        $box = $this->createUnit('Box');

        $packing = $this->createPacking('Box Pack', [
            ['level' => 1, 'unit' => $box],
            ['level' => 2, 'unit' => $piece],
        ]);

        $product = $this->createProduct(['name' => 'Snacks', 'price' => 15, 'discounted_price' => 15, 'quantity' => 200]);

        $this->attachPackagingToProduct($product, $packing, [
            ['level' => 1, 'unit' => $box, 'contains_qty' => 12, 'base_qty' => 12],
            ['level' => 2, 'unit' => $piece, 'contains_qty' => 1, 'base_qty' => 1],
        ]);

        $cart = $this->cartService->addToCart($product->id, 1, 'Registered', null, null, null, false, null, $box->id);

        // Set quantity to 5.5 Boxes
        $this->cartService->updateQuantity($cart->id, 5.5, 'Registered', 1);
        $cart->refresh();

        $this->assertEquals(5.5, (float) $cart->entered_qty);
        $this->assertEquals(66.0, (float) $cart->quantity); // 5.5 * 12 = 66
    }

    public function test_stock_validation_enabled_prevents_adding_more_than_available_batch_stock()
    {
        // Set validation disabled -> meaning stock is enforced
        quantity_validation::where('business_id', 1)->update(['product_quantity_validation' => 'disabled']);

        $product = $this->createProduct(['name' => 'Limited Item', 'quantity' => 5]);
        $batch = $this->createBatch($product, 5, 80, 100);

        // Adding 6 to batch of 5 should fail
        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/batch stock limit reached/i');

        $this->cartService->addToCart($product->id, 1, 'Registered', $batch->id, null, 6.0);
    }

    public function test_stock_validation_enabled_prevents_adding_more_than_available_product_stock()
    {
        quantity_validation::where('business_id', 1)->update(['product_quantity_validation' => 'disabled']);

        $product = $this->createProduct(['name' => 'Limited Stock Product', 'quantity' => 3]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/Insufficient stock|stock limit reached/i');

        $this->cartService->addToCart(
            $product->id,
            1,
            'Registered',
            null,
            null,
            4.0
        );
    }

    public function test_clear_cart_removes_all_user_items()
    {
        $product1 = $this->createProduct(['name' => 'P1', 'quantity' => 10]);
        $product2 = $this->createProduct(['name' => 'P2', 'quantity' => 10]);

        $this->cartService->addToCart($product1->id, 1, 'Registered');
        $this->cartService->addToCart($product2->id, 1, 'Registered');

        $this->assertEquals(2, PosCart::where('user_id', $this->user->id)->count());

        $this->cartService->clearCart();

        $this->assertEquals(0, PosCart::where('user_id', $this->user->id)->count());
    }

    public function test_remove_cart_item_deletes_item()
    {
        $product = $this->createProduct(['name' => 'Item', 'quantity' => 10]);
        $cart = $this->cartService->addToCart($product->id, 1, 'Registered');

        $this->assertDatabaseHas('pos_carts', ['id' => $cart->id]);

        $this->cartService->delete($cart->id);

        $this->assertDatabaseMissing('pos_carts', ['id' => $cart->id]);
    }
}
