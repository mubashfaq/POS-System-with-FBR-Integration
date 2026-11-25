<?php

namespace Tests\Browser;

use App\Models\Product;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PosDigitalCartTest extends DuskTestCase
{
    public function test_adding_same_product_twice_keeps_one_cart_row_and_increments_quantity(): void
    {
        $baseUrl = $this->requiredSetting('DUSK_POS_URL');
        $email = $this->requiredSetting('DUSK_POS_EMAIL');
        $user = User::where('email', $email)->firstOrFail();
        $business = $user->businesses()->whereIn('business_type', ['digital', 'both'])->firstOrFail();
        $product = Product::where('business_id', $business->id)
            ->where('has_variations', false)
            ->whereNull('default_packing_id')
            ->latest('id')
            ->firstOrFail();
        $productName = $product->name;

        $this->browse(function (Browser $browser) use ($baseUrl, $email, $business, $productName) {
            $browser->loginAs($email)
                ->visit($baseUrl . '/business-selection')
                ->clickAtXPath('//form[input[@name="business_id" and @value="' . $business->id . '"]]/button')
                ->visit($baseUrl . '/admin/digitalCart')
                ->waitFor('input[placeholder="Enter Product Name"]')
                ->click('input[role="combobox"]')
                ->pause(3000)
                ->waitFor('[role="option"]', 30)
                ->clickAtXPath('(//*[@role="option" and normalize-space(.)="Dusk POS Test Customer"])[1]')
                ->waitForText('Dusk POS Test Customer', 10)
                ->pause(1000);

            $browser->type('input[placeholder="Enter Product Name"]', $productName);
            $browser->waitUsing(20, 250, function () use ($browser, $productName) {
                return $this->clickProductCardWhenAvailable($browser, $productName);
            });

            $browser->waitUsing(20, 250, function () use ($browser, $productName) {
                return $this->cartState($browser, $productName) === [1, 1];
            });

            $browser->waitUsing(20, 250, function () use ($browser, $productName) {
                return $this->clickProductCardWhenAvailable($browser, $productName);
            });

            $browser->waitUsing(20, 250, function () use ($browser, $productName) {
                return $this->cartState($browser, $productName) === [1, 2];
            });

            $browser->assertScript($this->cartStateScript($productName), [1, 2]);
        });
    }

    /** @return array{int, int} */
    private function cartState(Browser $browser, string $productName): array
    {
        return array_map('intval', $browser->script('return ' . $this->cartStateScript($productName))[0]);
    }

    private function cartStateScript(string $productName): string
    {
        $productNameLiteral = json_encode($productName, JSON_THROW_ON_ERROR);

        return "(() => {"
            . "const rows = Array.from(document.querySelectorAll('.user-cart tbody tr'))"
            . ".filter(row => row.querySelector('td strong')?.textContent.trim() === {$productNameLiteral});"
            . "const quantityField = rows.length ? rows[0].querySelector('.qty') : null;"
            . "const quantity = quantityField ? Number(quantityField.value ?? quantityField.textContent.trim()) : 0;"
            . "return [rows.length, quantity];"
            . "})()";
    }

    private function clickProductCardWhenAvailable(Browser $browser, string $productName): bool
    {
        $prefix = json_encode(mb_substr($productName, 0, 18), JSON_THROW_ON_ERROR);

        return (bool) $browser->script(
            "return (() => { const prefix = {$prefix}; "
            . "const card = Array.from(document.querySelectorAll('.products-card-container p.product-name'))"
            . ".find(element => element.textContent.trim().startsWith(prefix)); "
            . "if (!card) return false; card.click(); return true; })()"
        )[0];
    }

    private function requiredSetting(string $name): string
    {
        $value = $_ENV[$name] ?? getenv($name) ?: '';
        $this->assertNotSame('', $value, "Set {$name} before running this Dusk test.");

        return $value;
    }
}
