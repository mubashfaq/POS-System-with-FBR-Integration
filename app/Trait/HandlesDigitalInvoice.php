<?php

namespace App\Trait;

use App\Models\Order;
use App\Models\OrderLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use App\Services\FbrTokenService;
use App\Services\UomConverter;

trait HandlesDigitalInvoice
{
    private function validateCustomInvoiceNumber(Request $request, ?Order $order = null): array
    {
        $businessId = session('business_id');

        $uniqueRule = Rule::unique('orders', 'custom_invoice_number')->where('business_id', $businessId);

        // When updating an existing order
        if ($order) {
            $uniqueRule->ignore($order->id);
        }

        return $request->validate([
            'custom_invoice_number' => [
                'nullable',
                'string',
                'max:100',
                $uniqueRule,
            ],
        ]);
    }

    private function formatCustomFieldsForName($customFields): string
    {
        if (empty($customFields) || !is_array($customFields)) {
            return '';
        }

        // Internal keys that shouldn't appear in the display name
        $skipKeys = ['batch_allocations'];

        $parts = [];
        foreach ($customFields as $key => $value) {
            if (in_array($key, $skipKeys, true)) {
                continue;
            }

            // Safety net: skip arrays/objects so this never breaks again
            if (!is_scalar($value) || $value === '') {
                continue;
            }

            $parts[] = ucfirst($key) . ': ' . $value;
        }

        return $parts ? ' (' . implode(', ', $parts) . ')' : '';
    }

    /**
     * Computes sales tax, further tax, and the tax-exclusive value for a
     * single order line. Shared by DB order-item creation and FBR item building
     * so both stay in sync.
     */
    private function calculateItemTax($product, $customer, float $unitPrice, float $enteredQty, float $baseQty): array
    {
        $lineTotal = round($unitPrice * $enteredQty, 2);

        $rateText = trim($product->rate_of_tax ?? '');
        $furtherTax = 0;

        if (str_ends_with($rateText, '%')) {
            $rate = floatval(str_replace('%', '', $rateText));
            $valueExTax = round($lineTotal, 2);
            $salesTax = round($valueExTax * ($rate / 100), 2);
        } else {
            preg_match('/\d+(?:\.\d+)?/', $rateText, $m);
            $ratePerUnit = (float) ($m[0] ?? 0);
            $salesTax = round($ratePerUnit * $baseQty, 2);
            $valueExTax = round($lineTotal, 2);
        }

        if (
            $customer->is_registered && strtolower($customer->is_registered) === 'unregistered'
            && $product->sale_type != '3rd Schedule Goods'
        ) {
            $furtherTax = round($valueExTax * (4 / 100), 2);
        }

        return [
            'lineTotal' => $lineTotal,
            'rateText' => $rateText,
            'valueExTax' => $valueExTax,
            'salesTax' => $salesTax,
            'furtherTax' => $furtherTax,
        ];
    }

    private function calculateWeightedCost(array $allocations, float $defaultCost): float
    {
        $totalQty = 0.0;
        $totalCost = 0.0;
        foreach ($allocations as $alloc) {
            $q = (float) ($alloc['qty'] ?? 0);
            $p = (float) ($alloc['cost'] ?? 0);
            $totalQty += $q;
            $totalCost += ($q * $p);
        }
        if ($totalQty > 0) {
            return round($totalCost / $totalQty, 4);
        }
        return round($defaultCost, 4);
    }

    /**
     * Builds the FBR "items" array from the order's parent cart lines.
     * Uses calculateItemTax() so tax figures stay identical to the DB order items.
     */
    private function buildFbrItems($parentCarts, $customer): array
    {
        $fbrItems = [];

        foreach ($parentCarts as $cart) {
            $product = $cart->product;
            if (!$product) {
                continue;
            }

            $factor = 1.0;
            if ($cart->packing_id) {
                $entered = (float) $cart->entered_qty;
                $c = UomConverter::toBase((int) $cart->packing_id, (int) $cart->qty_unit_id, $entered, $product->id);
                $factor = $c['factor'];
                $qty = $c['total_base'];
                $unitPrice = $cart->entered_unit_price
                    ?? (($cart->price_override ?? $cart->variation?->price ?? $product->discounted_price) * $factor);
            } else {
                $entered = $qty = (float) $cart->quantity;
                $unitPrice = $cart->price_override ?? $cart->variation?->price ?? $product->discounted_price;
            }

            $tax = $this->calculateItemTax($product, $customer, $unitPrice, $entered, $qty);
            $lineTotal = $tax['lineTotal'];
            $rateText = $tax['rateText'];
            $valueExTax = $tax['valueExTax'];
            $salesTax = $tax['salesTax'];
            $furtherTax = $tax['furtherTax'];

            $customFieldsSuffix = $this->formatCustomFieldsForName($cart->custom_fields);

            $fbrItems[] = [
                "hsCode" => $product->hsCode,
                "productDescription" => $product->name . ($cart->variation ? ' - ' . $cart->variation->label : '') . $customFieldsSuffix,
                "rate" => $rateText,
                "uoM" => $product->uom,

                // FLOAT banane ke liye (1.0, 50.0) - sends base quantity
                "quantity" => number_format((float) $qty, 2, '.', ''),
                "totalValues" => number_format(($lineTotal + $salesTax + $furtherTax), 2, '.', ''),
                "valueSalesExcludingST" => number_format((float) $valueExTax, 2, '.', ''),
                "fixedNotifiedValueOrRetailPrice" => number_format((float) ($product->fixed_notified_value_or_retail_price ?? 0), 2, '.', ''),
                "salesTaxApplicable" => number_format((float) $salesTax, 2, '.', ''),

                "salesTaxWithheldAtSource" => 0,
                "extraTax" => 0,
                "furtherTax" => number_format((float) $furtherTax, 2, '.', ''),

                // NULL handling
                "sroScheduleNo" => $product->sro_schedule ?: null,
                "fedPayable" => 0,
                "discount" => 0,
                "saleType" => $product->sale_type,
                "sroItemSerialNo" => $product->sro_item ?: null,
                "invoiceType" => 1,
            ];
        }

        return $fbrItems;
    }

    /**
     * Builds the FBR invoice payload from the order, customer, business,
     * and pre-built item lines.
     */
    private function buildFbrPayload($order, $customer, $business, array $fbrItems, $request): array
    {
        if (strtolower($customer->is_registered) === 'registered') {
            $buyerRegType = 'Registered';
            $SN = "SN001";
        } else {
            $buyerRegType = 'Unregistered';
            $SN = "SN002";
        }

        return [
            "buyerRegistrationType" => $buyerRegType,
            "invoiceType" => "Sale Invoice",
            "invoiceDate" => $request->orderDate,
            "sellerNTNCNIC" => $business->ntn,
            "sellerBusinessName" => $business->business_name,
            "sellerProvince" => strtolower($business->state),
            "sellerAddress" => $business->address ?: null,
            "buyerNTNCNIC" => $customer->ntn_cnic,
            "buyerBusinessName" => $customer->name,
            "buyerProvince" => $customer->province,
            "buyerAddress" => $customer->address,
            "invoiceRefNo" => "INV-" . $order->business_id . "-" . str_pad($order->invoice_number, 4, '0', STR_PAD_LEFT),
            "scenarioId" => $SN,
            "items" => $fbrItems
        ];
    }

    /**
     * Calls FBR's validateinvoicedata endpoint, logs the exchange, records
     * an OrderLog entry, and updates the order's api_status/error fields.
     * Returns the token, tokenUrlEnd (needed later for the post call), the
     * raw body, the parsed response, and the extracted status/error fields
     * so the caller can decide whether to commit or roll back.
     */
    private function submitFbrValidation($order, $userId, $businessId, array $fbrPayload): array
    {
        $tokens = FbrTokenService::getToken();
        if (is_array($tokens)) {
            $token = $tokens['digital_token'];
        } else {
            $token = $tokens;
        }

        $tokenUrlEnd = FbrTokenService::getTokenUrl();

        try {
            $response = Http::withOptions([
                'timeout' => 2420,
                'connect_timeout' => 2420,
            ])->withHeaders([
                        'Authorization' => "Bearer $token",
                        'Content-Type' => 'application/json',
                        'Accept-Encoding' => 'gzip, deflate, br',
                        'Accept' => '*/*'
                    ])->withBody(json_encode($fbrPayload), 'application/json')
                ->post("https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata$tokenUrlEnd");

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            info('Connection Exception: ' . $e->getMessage());
            DB::rollBack();
            return [
                'error' => response()->json([
                    'error' => 'Connection error while validating with FBR: ' . $e->getMessage(),
                ], 502),
            ];
        }
        $body = $response->body();

        // fix FBR invalid JSON (trailing comma)
        $cleanBody = preg_replace('/,\s*([}\]])/', '$1', $body);

        $responseJson = json_decode($cleanBody, true);

        /* ================= FBR API CALL ================= */
        Log::info('FBR Payload', [
            'order_id' => $order->id ?? null,
            'payload' => $fbrPayload,
            'validation_response_digital' => $responseJson,
        ]);

        Log::channel('fbr')->info('FBR Payload', [
            'order_id' => $order->id ?? null,
            'user_id' => $userId,
            'business_id' => $businessId,
            'payload' => $fbrPayload,
            'validation_response_digital' => $responseJson,
        ]);

        OrderLog::create([
            'order_id' => $order->id,
            'user_id' => $userId,
            'business_id' => $businessId,
            'request_payload' => $fbrPayload,
            'response' => $responseJson,
            'status_code' => $response->status(),
            'success' => $response->ok(),
        ]);

        $statusCode = data_get($responseJson, 'validationResponse.statusCode')
            ?: data_get($responseJson, 'validationResponse.invoiceStatuses.0.statusCode');
        $errorCode = data_get($responseJson, 'validationResponse.errorCode')
            ?: data_get($responseJson, 'validationResponse.invoiceStatuses.0.errorCode');

        if (str_contains($body, 'State : SUSPENDED')) {
            $errorMessage = 'FBR sandbox API is currently unavailable. Please try again later.';
        } else {
            $errorMessage = data_get($responseJson, 'validationResponse.error') ?: data_get($responseJson, 'error')
                ?: data_get($responseJson, 'validationResponse.invoiceStatuses.0.error');
        }

        /* ================= SAVE API STATUS & LOGS (NO ROLLBACK) ================= */
        Order::where('id', $order->id)->update([
            'api_status' => $response->status(),
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'api_message' => $response->ok(),
        ]);

        return [
            'token' => $token,
            'tokenUrlEnd' => $tokenUrlEnd,
            'body' => $body,
            'responseJson' => $responseJson,
            'statusCode' => $statusCode,
            'errorCode' => $errorCode,
            'errorMessage' => $errorMessage,
        ];
    }

    /**
     * Calls FBR's postinvoicedata endpoint, logs the exchange, records an
     * OrderLog entry, and returns a JsonResponse: either a failure response
     * (connection error, non-ok status, or missing invoice number) or null
     * on real success, along with the extracted invoice number for the caller.
     */
    private function submitFbrPost($order, $userId, $businessId, array $fbrPayload, string $token, string $tokenUrlEnd, array $responseJson): array
    {
        try {
            $post_api_response = Http::withOptions([
                'timeout' => 60,
                'connect_timeout' => 60,
            ])->withHeaders([
                        'Authorization' => "Bearer $token",
                        'Content-Type' => 'application/json',
                        // 'Accept-Encoding' => 'gzip, deflate, br',
                        'Accept' => 'application/json',
                    ])->withBody(json_encode($fbrPayload), 'application/json')
                ->post("https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata$tokenUrlEnd");
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::channel('fbr')->error('FBR Post Connection Exception', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);

            Order::where('id', $order->id)->update([
                'error_message' => 'Connection error while posting to FBR: ' . $e->getMessage(),
            ]);

            return [
                'error' => response()->json([
                    'error' => 'Order saved, but posting to FBR failed due to a connection error. It can be retried.',
                    'order' => $order,
                ], 502),
            ];
        }

        $postResponseJson = $post_api_response->json();
        $fbr_invoice_number = data_get($postResponseJson, 'invoiceNumber');
        $postErrorCode = data_get($postResponseJson, 'validationResponse.errorCode') ?: data_get($postResponseJson, 'errorCode')
            ?: data_get($postResponseJson, 'validationResponse.invoiceStatuses.0.errorCode');
        $postErrorMessage = data_get($postResponseJson, 'validationResponse.error') ?: data_get($postResponseJson, 'error')
            ?: data_get($postResponseJson, 'validationResponse.invoiceStatuses.0.error');

        Log::info('FBR Payload', [
            'order_id' => $order->id ?? null,
            'post_response_digital' => $postResponseJson,
        ]);

        Log::channel('fbr')->info('FBR Payload', [
            'order_id' => $order->id ?? null,
            'user_id' => $userId,
            'business_id' => $businessId,
            'post_response_digital' => $postResponseJson,
            'fbr_invoice_number' => $fbr_invoice_number,
        ]);

        OrderLog::create([
            'order_id' => $order->id,
            'user_id' => $userId,
            'business_id' => $businessId,
            'request_payload' => "POST API Response",
            'response' => $postResponseJson,
            'status_code' => $post_api_response->status(),
            'error_code' => $postErrorCode,
            'error_message' => $postErrorMessage,
            'success' => $post_api_response->ok() && !empty($fbr_invoice_number),
            'fbr_invoice_number' => $fbr_invoice_number,
        ]);

        // ---- THE ACTUAL FIX: check success before declaring victory ----
        if (!$post_api_response->ok() || empty($fbr_invoice_number)) {

            Order::where('id', $order->id)->update([
                'error_code' => $postErrorCode,
                'error_message' => $postErrorMessage ?? 'FBR post call failed with no invoice number returned',
            ]);

            return [
                'error' => response()->json([
                    'error' => 'Order was validated and saved, but FBR post failed. It will need to be retried.',
                    'error_code' => $postErrorCode,
                    'error_message' => $postErrorMessage,
                    'order' => $order,
                ], 502),
            ];
        }

        return [
            'fbr_invoice_number' => $fbr_invoice_number,
        ];
    }
}