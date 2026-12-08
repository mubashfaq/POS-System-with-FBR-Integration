@php
    $existingPackingLevels = [];
    $oldPackingLevels = old('packing_levels');

    if (is_array($oldPackingLevels)) {
        foreach ($oldPackingLevels as $item) {
            if (isset($item['unit_id'])) {
                $existingPackingLevels[$item['unit_id']] = [
                    'contains_qty' => $item['contains_qty'] ?? null,
                ];
            }
        }
    } elseif (isset($product) && $product && $product->packingLevels) {
        foreach ($product->packingLevels as $level) {
            $existingPackingLevels[$level->unit_id] = [
                'contains_qty' => (float) $level->contains_qty,
                'base_qty' => (float) $level->base_qty,
            ];
        }
    }
@endphp

{{-- ========== PACKAGING LEVELS & QUANTITIES ========== --}}
<div id="unitPricesCard" style="display: none;">

    <div class="unit-prices-header">
        <div class="unit-prices-heading">
            <div class="unit-prices-icon">
                <i class="fas fa-boxes"></i>
            </div>

            <div>
                <h6 class="unit-prices-title">Packaging Levels & Quantities</h6>
                <p class="unit-prices-description">
                    Configure packaging quantities for this product. Sale prices are automatically calculated from the product price.
                </p>
            </div>
        </div>

        <span class="unit-prices-badge">
            <i class="fas fa-layer-group mr-1"></i> Multi-Level Packaging
        </span>
    </div>

    <div class="unit-prices-body">

        <div class="unit-prices-info">
            <i class="fas fa-lightbulb"></i>
            <span>
                Enter the quantity each level contains of the next unit. The base unit (lowest level) is automatically assigned as this product's base unit. Prices are derived as <strong>Product Price &times; Conversion Factor</strong>.
            </span>
        </div>

        <div class="unit-prices-table-container">
            <table class="table unit-prices-table">
                <thead>
                    <tr>
                        <th style="width: 28%;">Packaging Level</th>
                        <th style="width: 28%;">Contains Quantity</th>
                        <th style="width: 22%;">Base Quantity</th>
                        <th style="width: 22%;">Calculated Sale Price</th>
                    </tr>
                </thead>

                <tbody id="unitPricesRows"></tbody>
            </table>
        </div>

    </div>
</div>

@push('style')
    <style>
        #unitPricesCard {
            margin-top: 24px;
            margin-bottom: 24px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 4px 18px rgba(15, 23, 42, .05);
            overflow: hidden;
        }

        #unitPricesCard .unit-prices-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 20px;
            background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
            border-bottom: 1px solid #e2e8f0;
        }

        #unitPricesCard .unit-prices-heading {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        #unitPricesCard .unit-prices-icon {
            display: inline-flex;
            width: 38px;
            height: 38px;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: rgba(253, 104, 2, .12);
            color: #fd6802;
            font-size: 16px;
            flex-shrink: 0;
        }

        #unitPricesCard .unit-prices-title {
            margin: 0;
            color: #0f172a;
            font-size: 14px;
            font-weight: 700;
        }

        #unitPricesCard .unit-prices-description {
            margin: 3px 0 0;
            color: #64748b;
            font-size: 12px;
        }

        #unitPricesCard .unit-prices-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 10px;
            border-radius: 999px;
            background: #fff3eb;
            color: #fd6802;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: .3px;
            border: 1px solid rgba(253, 104, 2, .2);
        }

        #unitPricesCard .unit-prices-body {
            padding: 18px 20px 20px;
        }

        #unitPricesCard .unit-prices-info {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 16px;
            padding: 12px 14px;
            border-radius: 8px;
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            color: #166534;
            font-size: 12px;
            line-height: 1.55;
        }

        #unitPricesCard .unit-prices-info i {
            margin-top: 2px;
            color: #16a34a;
        }

        #unitPricesCard .unit-prices-table-container {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            overflow: hidden;
        }

        #unitPricesCard .unit-prices-table {
            width: 100%;
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }

        #unitPricesCard .unit-prices-table thead th {
            padding: 11px 14px;
            background: #f8fafc;
            color: #475569;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .4px;
            border-bottom: 1px solid #e2e8f0;
            border-top: none;
        }

        #unitPricesCard .unit-prices-table tbody td {
            padding: 12px 14px;
            vertical-align: middle;
            border-top: 1px solid #f1f5f9;
            color: #1e293b;
            font-size: 13px;
        }

        #unitPricesCard .unit-prices-table tbody tr:last-child td {
            border-bottom: none;
        }

        #unitPricesCard .unit-prices-table tbody tr:hover {
            background-color: #fafbfc;
        }

        #unitPricesCard .unit-level-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
            background: #f1f5f9;
            color: #475569;
            font-size: 11px;
            font-weight: 700;
            margin-right: 6px;
        }

        #unitPricesCard .unit-price-unit {
            font-weight: 700;
            color: #0f172a;
        }

        #unitPricesCard .unit-price-short-name {
            color: #94a3b8;
            font-size: 12px;
            margin-left: 4px;
        }

        #unitPricesCard .unit-price-factor {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 6px;
            background: #eff6ff;
            color: #1d4ed8;
            font-weight: 600;
            font-size: 12px;
        }

        #unitPricesCard .unit-price-val {
            font-weight: 700;
            color: #166534;
            font-size: 13px;
        }

        #unitPricesCard .unit-price-input {
            max-width: 130px;
            height: 38px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            font-size: 13px;
            font-weight: 600;
            color: #0f172a;
            padding: 6px 10px;
        }

        #unitPricesCard .unit-price-input:focus {
            border-color: #fd6802;
            box-shadow: 0 0 0 3px rgba(253, 104, 2, .12);
        }

        @media (max-width: 767.98px) {
            #unitPricesCard .unit-prices-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
@endpush

@push('script')
    <script>
        $(document).ready(function() {
            const existingPackingLevels = @json($existingPackingLevels);
            const currentProductId = @json(isset($product) && $product ? $product->id : null);
            let currentLevelsData = [];

            function escapeHtml(value) {
                return String(value ?? '').replace(/[&<>"']/g, function(char) {
                    return {
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#039;'
                    }[char];
                });
            }

            function getProductBasePrice() {
                const discountedInput = $('input[name="discounted_price"]');
                const priceInput = $('input[name="price"]');
                const discVal = discountedInput.length ? parseFloat(discountedInput.val()) : NaN;
                const priceVal = priceInput.length ? parseFloat(priceInput.val()) : NaN;

                if (!isNaN(discVal) && discVal > 0) return discVal;
                if (!isNaN(priceVal) && priceVal > 0) return priceVal;
                return 0;
            }

            function recalculateCascade() {
                if (!currentLevelsData || !currentLevelsData.length) return;

                const n = currentLevelsData.length;
                // Last level is always base unit with factor = 1
                const baseQuantities = new Array(n).fill(1);

                // Read input values
                const containsValues = [];
                for (let i = 0; i < n; i++) {
                    if (i === n - 1) {
                        containsValues.push(1);
                    } else {
                        const input = $(`#contains_qty_${i}`);
                        const val = parseFloat(input.val());
                        containsValues.push(!isNaN(val) && val > 0 ? val : 1);
                    }
                }

                // Cascade backwards from base unit (n-1) to level 0 (largest)
                for (let i = n - 2; i >= 0; i--) {
                    baseQuantities[i] = containsValues[i] * baseQuantities[i + 1];
                }

                const basePrice = getProductBasePrice();
                const baseUnitTitle = currentLevelsData[n - 1]?.name || 'Base Unit';

                for (let i = 0; i < n; i++) {
                    const factor = baseQuantities[i];
                    const factorSpan = $(`#base_qty_text_${i}`);
                    if (factorSpan.length) {
                        factorSpan.text(`${factor} ${baseUnitTitle}`);
                    }

                    const priceSpan = $(`#calc_price_${i}`);
                    if (priceSpan.length) {
                        const unitSalePrice = (basePrice * factor).toFixed(2);
                        priceSpan.text(`Rs. ${Number(unitSalePrice).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`);
                    }
                }
            }

            function loadPackingLevels(packingId) {
                const card = $('#unitPricesCard');
                const rows = $('#unitPricesRows');

                if (!packingId) {
                    card.hide();
                    rows.empty();
                    currentLevelsData = [];
                    return;
                }

                let url = `/admin/packings/${encodeURIComponent(packingId)}/levels`;
                if (currentProductId) {
                    url += `?product_id=${encodeURIComponent(currentProductId)}`;
                }

                $.get(url)
                    .done(function(res) {
                        rows.empty();

                        if (!res.levels || !res.levels.length) {
                            card.hide();
                            currentLevelsData = [];
                            return;
                        }

                        currentLevelsData = res.levels;
                        const n = currentLevelsData.length;

                        // Auto-assign product unit to packing base unit if available
                        if (res.base_unit_id) {
                            const unitSelect = $('#product_unit_id');
                            if (unitSelect.length && String(unitSelect.val()) !== String(res.base_unit_id)) {
                                unitSelect.val(res.base_unit_id).trigger('change.select2');
                            }
                        }

                        res.levels.forEach(function(lvl, idx) {
                            const isLast = idx === n - 1;
                            const existing = existingPackingLevels[lvl.unit_id];
                            let defaultContains = '';
                            if (isLast) {
                                defaultContains = 1;
                            } else if (existing && existing.contains_qty) {
                                defaultContains = existing.contains_qty;
                            } else if (lvl.contains_qty) {
                                defaultContains = lvl.contains_qty;
                            } else {
                                defaultContains = 1;
                            }

                            const nextUnitName = !isLast && res.levels[idx + 1] ? res.levels[idx + 1].name : '';

                            const row = `
                            <tr>
                                <td>
                                    <span class="unit-level-badge">Level ${idx + 1}</span>
                                    <span class="unit-price-unit">${escapeHtml(lvl.name)}</span>
                                    <span class="unit-price-short-name">(${escapeHtml(lvl.short_name)})</span>
                                    ${isLast ? '<span class="badge badge-success ml-2">Base Unit</span>' : ''}
                                    <input type="hidden" name="packing_levels[${idx}][unit_id]" value="${escapeHtml(lvl.unit_id)}">
                                    <input type="hidden" name="packing_levels[${idx}][level]" value="${idx + 1}">
                                </td>
                                <td>
                                    ${isLast ? `
                                        <div class="d-flex align-items-center text-muted font-weight-bold">
                                            <i class="fas fa-check-circle text-success mr-2"></i> 1 (Base Unit)
                                            <input type="hidden" name="packing_levels[${idx}][contains_qty]" value="1">
                                        </div>
                                    ` : `
                                        <div class="d-flex align-items-center">
                                            <input
                                                type="number"
                                                step="0.0001"
                                                min="0.0001"
                                                id="contains_qty_${idx}"
                                                name="packing_levels[${idx}][contains_qty]"
                                                value="${escapeHtml(defaultContains)}"
                                                class="form-control unit-price-input contains-qty-input mr-2"
                                                placeholder="e.g. 12"
                                                required>
                                            <small class="text-muted">of ${escapeHtml(nextUnitName)}</small>
                                        </div>
                                    `}
                                </td>
                                <td>
                                    <span class="unit-price-factor" id="base_qty_text_${idx}">
                                        ${escapeHtml(lvl.base_qty || 1)} Base Units
                                    </span>
                                </td>
                                <td>
                                    <span class="unit-price-val" id="calc_price_${idx}">
                                        Rs. 0.00
                                    </span>
                                </td>
                            </tr>
                            `;

                            rows.append(row);
                        });

                        card.show();
                        recalculateCascade();
                    })
                    .fail(function() {
                        card.hide();
                        rows.empty();
                        currentLevelsData = [];
                    });
            }

            // Sync base unit when default packing is selected
            $('#default_packing_id')
                .off('change.packingLevels')
                .on('change.packingLevels', function() {
                    const packingId = $(this).val();
                    const selectedOpt = $(this).find('option:selected');
                    const baseUnit = selectedOpt.data('base-unit');

                    if (baseUnit) {
                        $('#product_unit_id').val(baseUnit).trigger('change.select2');
                    }

                    loadPackingLevels(packingId);
                });

            // Recalculate on quantity or price changes
            $(document).on('input change', '.contains-qty-input', function() {
                recalculateCascade();
            });

            $('input[name="price"], input[name="discounted_price"], input[name="discount"]').on('input change', function() {
                recalculateCascade();
            });

            // Initial setup
            const initialPacking = $('#default_packing_id').val();
            if (initialPacking) {
                loadPackingLevels(initialPacking);
            }
        });
    </script>
@endpush
