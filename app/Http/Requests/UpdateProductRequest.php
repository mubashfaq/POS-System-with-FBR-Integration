<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('default_packing_id')) {
            $packing = \App\Models\Packing::find($this->input('default_packing_id'));
            if ($packing && $packing->base_unit_id) {
                $this->merge(['unit_id' => $packing->base_unit_id]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $productId = $this->route('product'); // Get the product ID from the route

        $businessId = session('business_id');
        if (!$businessId && $this->attributes->has('business')) {
            $businessId = $this->attributes->get('business')->id;
        }

        $businessType = \App\Models\Business::where('id', $businessId)->value('business_type');

        $rules = [
            'product_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($productId)],
            'sku' => [
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'sku')->where(fn($query) => $query->where('business_id', $businessId))
                    ->ignore($productId),
            ],
            'description' => 'nullable|string',
            'category_id' => 'nullable|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'unit_id' => 'nullable|exists:units,id',
            'default_packing_id' => 'nullable|exists:packings,id',
            'packing_levels' => 'nullable|array',
            'packing_levels.*.unit_id' => 'required_with:packing_levels|exists:units,id',
            'packing_levels.*.contains_qty' => 'nullable|numeric|gt:0',
            'price' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0|required_with:discount_type',
            'discount_type' => 'nullable|required_with:discount',
            'purchase_price' => 'required|numeric|min:0',
            'quantity' => 'nullable|integer|min:0',
            'expire_date' => 'nullable|date',
            'status' => 'nullable|boolean',
            'variations' => 'nullable|array|min:1',
            'variations.*.id' => 'nullable|integer',
            'variations.*.options' => 'required|array|min:1',
            'variations.*.options.*' => 'required|string|max:100',
            'variations.*.sku' => ['nullable', 'string', 'max:100', 'distinct'],
            'variations.*.price' => 'required|numeric|min:0',
            'fixed_notified_value_or_retail_price' => [
                Rule::requiredIf(fn() => strtolower(trim((string) $this->input('sale_type'))) === '3rd schedule goods'),
                'nullable',
                'string',
                'min:1',
            ],
        ];


        foreach ($this->input('variations', []) as $i => $row) {
            $rules["variations.$i.sku"][] = Rule::unique('product_variations', 'sku')
                ->ignore($row['id'] ?? null);
        }

        if ($businessType === 'pos' || $businessType === 'pral') {
            $rules['PCTCode'] = 'required|string|max:255';
            $rules['pos_sale_tax'] = 'required|string|max:255';
        } else {
            // ✅ New fields
            $rules['hsCode'] = 'required|string|max:255';
            $rules['hs_description'] = 'required|string';
            $rules['rate_of_tax'] = 'required|string|max:255';
            $rules['salesTaxWithheldAtSource'] = ['required', 'numeric', 'min:0', 'regex:/^\d+(\.\d{1,2})?$/'];
            $rules['sale_type'] = 'required|string|max:255';
            $rules['sro_item'] = 'nullable|string|max:10';
            $rules['uom'] = 'required|string|max:255';
            $rules['sro_schedule'] = 'nullable|string|max:255';
        }

        return $rules;
    }

    public function withValidator($validator)
    {
        $validator->after(function ($v) {
            $packingId = $this->input('default_packing_id');
            if ($packingId) {
                $packing = \App\Models\Packing::find($packingId);
                if (!$packing) {
                    $v->errors()->add('default_packing_id', 'Selected packing does not exist.');
                }
            }
        });
    }
}
