<?php

namespace Tests\Browser;

use App\Models\Product;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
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
            ->where('sku', 'DUSK-CART-TEST-001')
            ->firstOrFail();
        $productName = $product->name;

        $this->browse(function (Browser $browser) use ($baseUrl, $user, $business, $productName) {
            $browser->loginAs($user)
                ->visit($baseUrl . '/business-selection')
                ->clickAtXPath('//form[input[@name="business_id" and @value="' . $business->id . '"]]/button')
                ->visit($baseUrl . '/admin/digitalCart')
                ->waitFor('input[placeholder="Enter Product Name"]');

            $browser->script("window.__duskRequests = []; window.__duskClicks = []; document.addEventListener('click', e => { const card = e.target.closest('.products-card-container > div'); if (card) window.__duskClicks.push(card.innerText); }, true); const originalOpen = XMLHttpRequest.prototype.open; const originalSend = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.open = function(method, url) { this.__duskUrl = url; return originalOpen.apply(this, arguments); }; XMLHttpRequest.prototype.send = function() { this.addEventListener('loadend', () => { if (this.status >= 400) window.__duskRequests.push({url: this.__duskUrl, status: this.status, body: this.responseText.slice(0, 500)}); }); return originalSend.apply(this, arguments); }");

            $browser->click('input[role="combobox"]')
                ->pause(3000)
                ->waitFor('[role="option"]', 30)
                ->type('input[role="combobox"]', 'Dusk POS Test Customer')
                ->keys('input[role="combobox"]', WebDriverKeys::ARROW_DOWN, WebDriverKeys::ENTER)
                ->waitUsing(10, 250, function () use ($browser) {
                    return (bool) $browser->script(
                        "return document.querySelector('[class*=\"singleValue\"]')?.textContent.trim() === 'Dusk POS Test Customer'"
                    )[0];
                })
                ->pause(1000);

            $browser->type('input[placeholder="Enter Product Name"]', $productName);
            $browser->waitUsing(20, 250, function () use ($browser, $productName) {
                return $this->clickProductCardWhenAvailable($browser, $productName);
            });

            $this->waitForCartState($browser, $productName, [1, 1]);

            $browser->waitUsing(20, 250, function () use ($browser, $productName) {
                return $this->clickProductCardWhenAvailable($browser, $productName);
            });

            $this->waitForCartState($browser, $productName, [1, 2]);

            $browser->assertScript($this->cartStateScript($productName), [1, 2]);
        });
    }

    /** @return array{int, int} */
    private function cartState(Browser $browser, string $productName): array
    {
        return array_map('intval', $browser->script('return ' . $this->cartStateScript($productName))[0]);
    }

    /** @param array{int, int} $expected */
    private function waitForCartState(Browser $browser, string $productName, array $expected): void
    {
        try {
            $browser->waitUsing(20, 250, function () use ($browser, $productName, $expected) {
                return $this->cartState($browser, $productName) === $expected;
            });
        } catch (\Facebook\WebDriver\Exception\TimeoutException $exception) {
            $name = json_encode($productName, JSON_THROW_ON_ERROR);
            $diagnostics = $browser->script(
                "return (() => { const name = {$name}; "
                . "const rows = Array.from(document.querySelectorAll('.user-cart tbody tr')); "
                . "return {url: location.href, matchingRows: rows.filter(row => row.innerText.includes(name)).map(row => row.innerText), requests: window.__duskRequests, clicks: window.__duskClicks, "
                . "allRows: rows.map(row => row.innerText), pageText: document.body.innerText.slice(-2500)}; })()"
            )[0];

            fwrite(STDERR, "Dusk cart diagnostics: " . json_encode($diagnostics) . PHP_EOL);
            throw $exception;
        }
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
        $prefix = $this->xpathLiteral(mb_substr($productName, 0, 18));
        $xpath = '//div[contains(@class,"products-card-container")]//p[contains(@class,"product-name") and starts-with(normalize-space(.), ' . $prefix . ')]';

        $xpathLiteral = json_encode($xpath, JSON_THROW_ON_ERROR);
        $found = (bool) $browser->script(
            "return document.evaluate({$xpathLiteral}, document, null, XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue !== null"
        )[0];

        if (!$found) {
            return false;
        }

        $browser->clickAtXPath($xpath);

        return true;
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
