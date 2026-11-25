<?php

namespace Tests\Browser;

use App\Models\Product;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PosDigitalNewCartTest extends DuskTestCase
{
    public function test_adding_same_product_twice_shows_two_cart_rows(): void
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
                ->visit($baseUrl . '/admin/digitalCartNew')
                ->waitForText('Products Details')
                ->click('input[role="combobox"]')
                ->pause(3000)
                ->waitForText('Dusk POS Test Customer', 30)
                ->clickAtXPath('(//*[@role="option" and normalize-space(.)="Dusk POS Test Customer"])[1]')
                ->waitForText('Dusk POS Test Customer', 10)
                ->pause(1000)
                ->waitForText('No products added. Click "+ Add More" to add a row.');

            $browser->press('+ Add More');
            $this->addProductThroughCartPicker($browser, $productName);
            $browser->waitUsing(10, 250, function () use ($browser, $productName) {
                return $this->visibleCartRows($browser, $productName) === 1;
            });

            $browser->press('+ Add More');
            $this->addProductThroughCartPicker($browser, $productName);

            $browser->waitUsing(10, 250, function () use ($browser, $productName) {
                return $this->visibleCartRows($browser, $productName) === 2;
            });

            $browser->assertScript($this->cartRowCountScript($productName), 2);
        });
    }

    private function addProductThroughCartPicker(Browser $browser, string $productName): void
    {
        $browser->waitFor('.table-responsive .cart-pd-dropdown > button', 10)
            ->click('.table-responsive .cart-pd-dropdown > button')
            ->waitFor('input[placeholder="Search product…"]')
            ->type('input[placeholder="Search product…"]', $productName)
            ->waitForText($productName, 20)
            ->clickAtXPath(
                '//button[contains(@class,"dropdown-item")][.//span[normalize-space(.)=' . $this->xpathLiteral($productName) . ']]'
            );
    }

    private function visibleCartRows(Browser $browser, string $productName): int
    {
        return (int) $browser->script('return ' . $this->cartRowCountScript($productName))[0];
    }

    private function cartRowCountScript(string $productName): string
    {
        $productNameLiteral = json_encode($productName, JSON_THROW_ON_ERROR);

        return "Array.from(document.querySelectorAll('.table-responsive table tbody tr'))"
            . ".filter(row => row.querySelector('td strong')?.textContent.trim() === {$productNameLiteral}).length";
    }

    private function xpathLiteral(string $value): string
    {
        if (!str_contains($value, "'")) {
            return "'{$value}'";
        }

        if (!str_contains($value, '"')) {
            return '"' . $value . '"';
        }

        return "concat('" . str_replace("'", "', \"'\", '", $value) . "')";
    }

    private function requiredSetting(string $name): string
    {
        $value = $_ENV[$name] ?? getenv($name) ?: '';
        $this->assertNotSame('', $value, "Set {$name} before running this Dusk test.");

        return $value;
    }
}
