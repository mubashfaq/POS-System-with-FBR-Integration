<?php

namespace Tests\Browser;

use App\Models\Product;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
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
            ->where('sku', 'DUSK-CART-TEST-001')
            ->firstOrFail();
        $productName = $product->name;

        $this->browse(function (Browser $browser) use ($baseUrl, $user, $business, $productName) {
            $browser->loginAs($user)
                ->visit($baseUrl . '/business-selection')
                ->clickAtXPath('//form[input[@name="business_id" and @value="' . $business->id . '"]]/button')
                ->visit($baseUrl . '/admin/digitalCartNew')
                ->waitFor('.table-responsive table tbody', 30);

            $browser->script("window.__duskRequests = []; window.__duskClicks = []; document.addEventListener('click', e => { const button = e.target.closest('button.dropdown-item'); if (button) window.__duskClicks.push(button.innerText); }, true); const originalOpen = XMLHttpRequest.prototype.open; const originalSend = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.open = function(method, url) { this.__duskUrl = url; return originalOpen.apply(this, arguments); }; XMLHttpRequest.prototype.send = function() { this.addEventListener('loadend', () => { if (this.status >= 400) window.__duskRequests.push({url: this.__duskUrl, status: this.status, body: this.responseText.slice(0, 500)}); }); return originalSend.apply(this, arguments); }");

            $browser->click('input[role="combobox"]')
                ->pause(3000)
                ->waitForText('Dusk POS Test Customer', 30)
                ->type('input[role="combobox"]', 'Dusk POS Test Customer')
                ->keys('input[role="combobox"]', WebDriverKeys::ARROW_DOWN, WebDriverKeys::ENTER)
                ->waitUsing(10, 250, function () use ($browser) {
                    return (bool) $browser->script(
                        "return document.querySelector('[class*=\"singleValue\"]')?.textContent.trim() === 'Dusk POS Test Customer'"
                    )[0];
                })
                ->pause(1000)
                ->waitForText('No products added. Click "+ Add More" to add a row.');

            $browser->press('+ Add More');
            $this->addProductThroughCartPicker($browser, $productName);
            $this->waitForCartRows($browser, $productName, 1);

            $browser->press('+ Add More');
            $this->addProductThroughCartPicker($browser, $productName);

            $this->waitForCartRows($browser, $productName, 2);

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

    private function waitForCartRows(Browser $browser, string $productName, int $expected): void
    {
        try {
            $browser->waitUsing(10, 250, function () use ($browser, $productName, $expected) {
                return $this->visibleCartRows($browser, $productName) === $expected;
            });
        } catch (\Facebook\WebDriver\Exception\TimeoutException $exception) {
            $name = json_encode($productName, JSON_THROW_ON_ERROR);
            $diagnostics = $browser->script(
                "return (() => { const name = {$name}; "
                . "const rows = Array.from(document.querySelectorAll('.table-responsive table tbody tr')); "
                . "return {url: location.href, matchingRows: rows.filter(row => row.innerText.includes(name)).map(row => row.innerText), requests: window.__duskRequests, clicks: window.__duskClicks, "
                . "allRows: rows.map(row => row.innerText), pageText: document.body.innerText.slice(-2500)}; })()"
            )[0];

            fwrite(STDERR, "Dusk cart diagnostics: " . json_encode($diagnostics) . PHP_EOL);
            throw $exception;
        }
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
