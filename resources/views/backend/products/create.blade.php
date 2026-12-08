@extends('backend.master')

@section('title', 'Create Product')

@section('content')
    <div class="card">
        <div class="card-body">
            <form action="{{ route('backend.admin.products.store') }}" method="post" class="accountForm"
                enctype="multipart/form-data">
                @csrf
                <div class="card-body">
                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label for="title" class="form-label">
                                Name
                                <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" placeholder="Enter title" name="name"
                                value="{{ old('name') }}" required>
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="sku" class="form-label">
                                Sku
                                <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" placeholder="Enter sku" name="sku"
                                value="{{ old('sku') }}" required>
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="brand_id" class="form-label">
                                Brand
                            </label>
                            <select class="form-control select2" style="width: 100%;" name="brand_id">
                                <option value="">Select Brand</option>
                                @foreach ($brands as $item)
                                    <option value={{ $item->id }} {{ old('brand_id') == $item->id ? 'selected' : '' }}>
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="category_id" class="form-label">
                                Category
                            </label>
                            <select class="form-control select2" style="width: 100%;" name="category_id">
                                <option value="">Select Category</option>
                                @foreach ($categories as $item)
                                    <option value={{ $item->id }}
                                        {{ old('category_id') == $item->id ? 'selected' : '' }}>
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="price" class="form-label">
                                Price
                                <span class="text-danger">*</span>
                            </label>
                            <input type="number" step="0.01" min="0" class="form-control"
                                placeholder="Enter price" name="price" value="{{ old(format_decimal('price')) }}" required>
                        </div>
                        @if ($business_type === 'pos' || $business_type === 'pral')
                            <div class="mb-3 col-md-6">
                                <label for="pct_code" class="form-label">
                                    PCT Code
                                    <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" name="PCTCode" id="pct_code"
                                    placeholder="Enter PCT Code" required>
                            </div>
                            <div class="mb-3 col-md-6">
                                <label for="pos_sale_tax" class="form-label">
                                    POS Sale Tax
                                    <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" name="pos_sale_tax" id="pos_sale_tax"
                                    placeholder="Enter POS Sale Tax" required>
                            </div>
                        @else
                            {{-- ========================= HS CODE -> DESCRIPTION / UOM ========================= --}}
                            @if ($fbrIntegration)
                                <div class="mb-3 col-md-6">
                                    <label for="hsCode" class="form-label">Hs Code <span
                                            class="text-danger">*</span></label>
                                    <select class="form-control select2" name="hsCode" id="hsCode" required>
                                        <option value="">Select HS Code</option>
                                        @foreach ($hsCodes as $code)
                                            <option value="{{ $code->hs_code }}"
                                                {{ old('hs_code') == $code->hs_code ? 'selected' : '' }}>
                                                {{ $code->hs_code }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="description" class="form-label">Description <span
                                            class="text-danger">*</span></label>
                                    <textarea rows="3" cols="50" name="hs_description" id="description" class="form-control" readonly></textarea>
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="uom" class="form-label">UOM <span class="text-danger">*</span></label>
                                    <select id="uom" class="form-control select2" style="width: 100%;" name="uom"
                                        required>
                                        <option value="">Select Unit</option>
                                    </select>
                                </div>
                            @else
                                <div class="mb-3 col-md-6">
                                    <label for="hsCode" class="form-label">Hs Code <span
                                            class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="hsCode" id="hsCode"
                                        placeholder="Enter HS Code" value="{{ old('hsCode') }}" required>
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="description" class="form-label">Description <span
                                            class="text-danger">*</span></label>
                                    <textarea rows="3" cols="50" name="hs_description" id="description" class="form-control"
                                        placeholder="Enter Description">{{ old('hs_description') }}</textarea>
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="uom" class="form-label">UOM <span
                                            class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="uom" id="uom"
                                        placeholder="Enter UOM" value="{{ old('uom') }}" required>
                                </div>
                            @endif

                            <div class="mb-3 col-md-6">
                                <label for="salesTaxWithheldAtSource" class="form-label">
                                    sales Tax HeldAtSource <span class="text-danger">*</span>
                                </label>
                                <input type="number" class="form-control" placeholder="Enter sales Tax HeldAtSource"
                                    name="salesTaxWithheldAtSource" value="0" required>
                            </div>

                            {{-- ========================= SALE TYPE -> RATE OF TAX -> SRO SCHEDULE -> SRO ITEM ========================= --}}
                            @if ($fbrIntegration)
                                <div class="mb-3 col-md-6">
                                    <label for="sale_type" class="form-label">Sale Type <span
                                            class="text-danger">*</span></label>
                                    <input type="hidden" name="sale_type_id" id="sale_type_id">
                                    <select class="form-control select2" style="width: 100%;" name="sale_type"
                                        id="sale_type" required>
                                        <option value="">Select Sale Type</option>
                                        @foreach ($saleTypes as $st)
                                            <!-- <option value="{{ $st->transactioN_DESC }}" {{ old('id') == $st->id ? 'selected' : '' }}>
                                                        {{ $st->transactioN_DESC }}
                                                    </option> -->
                                            <option value="{{ $st->transactioN_DESC }}"
                                                {{ old('sale_type', $product->sale_type ?? '') == $st->transactioN_DESC ? 'selected' : '' }}>
                                                {{ $st->transactioN_DESC }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="rate_of_tax_id" class="form-label">Rate of Tax <span
                                            class="text-danger">*</span></label>
                                    <select class="form-control select2" style="width: 100%;" name="rate_of_tax"
                                        id="rate_of_tax" required>
                                        <option value="">Select Sale Tax</option>
                                    </select>
                                    <input type="hidden" name="rate_of_tax_id" id="rate_of_tax_id">
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="sro_schedule" class="form-label">Sro Schedule</label>
                                    <select class="form-control select2" style="width: 100%;" name="sro_schedule"
                                        id="sro_schedule">
                                        <option value="">Select SRO Schedule</option>
                                    </select>
                                    <input type="hidden" id="sro_schedule_id" name="sro_schedule_id">
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="sro_item" class="form-label">Sro Item Code</label>
                                    <select class="form-control select2" style="width: 100%;" name="sro_item"
                                        id="sro_item">
                                        <option value="">Select SRO Item</option>
                                    </select>
                                    <input type="hidden" id="sro_item_id" name="sro_item_id">
                                </div>

                                <div class="mb-3 col-md-6" id="retail_price_wrapper" style="display:none;">
                                    <label for="fixed_notified_value_or_retail_price" class="form-label">
                                        Retail Price (MRP) <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" step="0.01" min="1" class="form-control"
                                        name="fixed_notified_value_or_retail_price"
                                        id="fixed_notified_value_or_retail_price"
                                        value="{{ old('fixed_notified_value_or_retail_price', $product->fixed_notified_value_or_retail_price ?? '') }}"
                                        placeholder="Enter retail price">
                                </div>
                            @else
                                <div class="mb-3 col-md-6">
                                    <label for="sale_type" class="form-label">Sale Type <span
                                            class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="sale_type" id="sale_type"
                                        placeholder="Enter Sale Type" value="{{ old('sale_type') }}" required>
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="rate_of_tax" class="form-label">Rate of Tax <span
                                            class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="rate_of_tax" id="rate_of_tax"
                                        placeholder="Enter Rate of Tax" value="{{ old('rate_of_tax') }}" required>
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="sro_schedule" class="form-label">Sro Schedule</label>
                                    <input type="text" class="form-control" name="sro_schedule" id="sro_schedule"
                                        placeholder="Enter Sro Schedule" value="{{ old('sro_schedule') }}">
                                </div>

                                <div class="mb-3 col-md-6">
                                    <label for="sro_item" class="form-label">Sro Item Code</label>
                                    <input type="text" class="form-control" name="sro_item" id="sro_item"
                                        placeholder="Enter Sro Item Code" value="{{ old('sro_item') }}">
                                </div>

                                <div class="mb-3 col-md-6" id="retail_price_wrapper" style="display:none;">
                                    <label for="fixed_notified_value_or_retail_price" class="form-label">
                                        Retail Price (MRP) <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" step="0.01" min="1" class="form-control"
                                        name="fixed_notified_value_or_retail_price"
                                        id="fixed_notified_value_or_retail_price"
                                        value="{{ old('fixed_notified_value_or_retail_price', $product->fixed_notified_value_or_retail_price ?? '') }}"
                                        placeholder="Enter retail price">
                                </div>
                            @endif
                        @endif





                        <div class="mb-3 col-md-6">
                            <label for="discount_type" class="form-label">
                                Discount Type
                            </label>
                            <select class="form-control form-select" name="discount_type">
                                <option value="">Select Discount Type</option>
                                <option value="fixed" {{ old('discount_type') == 'fixed' ? 'selected' : '' }}>
                                    Fixed
                                </option>
                                <option value="percentage" {{ old('discount_type') == 'percentage' ? 'selected' : '' }}>
                                    Percentage
                                </option>
                            </select>
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="purchase_price" class="form-label">
                                Purchase Price
                                <span class="text-danger">*</span>
                            </label>
                            <input type="number" step="0.01" min="0" class="form-control"
                                placeholder="Enter purchase Price" name="purchase_price"
                                value="{{ old(format_decimal('purchase_price')) }}" required>
                        </div>

                        <div class="mb-3 col-md-6">
                            <label for="default_packing_id" class="form-label">
                                Default Packing
                            </label>
                            <select class="form-control select2" style="width: 100%;" name="default_packing_id"
                                id="default_packing_id">
                                <option value="">Select Default Packing</option>
                                @foreach ($packings as $item)
                                    <option value="{{ $item->id }}" data-base-unit="{{ $item->base_unit_id }}"
                                        {{ old('default_packing_id') == $item->id ? 'selected' : '' }}>
                                        {{ $item->name }} ({{ $item->summary }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="discount_value" class="form-label">
                                Discount Amount
                            </label>
                            <input type="number" step="0.01" min="0" class="form-control"
                                placeholder="Enter discount" name="discount" value="{{ old('discount') }}">
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="thumbnailInput" class="form-label">
                                Image
                            </label>
                            <div class="image-upload-container" id="imageUploadContainer">
                                <input type="file" class="form-control" name="product_image" id="thumbnailInput"
                                    accept="image/*" style="display: none;">
                                <div class="thumb-preview" id="thumbPreviewContainer">
                                    <img src="{{ asset('backend/assets/images/blank.png') }}" alt="Thumbnail Preview"
                                        class="img-thumbnail d-none" id="thumbnailPreview">
                                    <div class="upload-text">
                                        <i class="fas fa-plus-circle"></i>
                                        <span>Upload Image</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3 col-md-12">
                            <label for="description" class="form-label">
                                Description
                            </label>
                            <textarea class="form-control" placeholder="Enter description" name="description">{{ old('description') }}</textarea>
                        </div>

                        <div class="mb-3 col-md-6">
                            <label for="expire_date" class="form-label">
                                Expire date
                            </label>
                            <div class="input-group date" id="reservationdate" data-target-input="nearest">
                                <input type="text" placeholder="Enter product expire date"
                                    class="form-control datetimepicker-input" data-target="#reservationdate"
                                    name="expire_date" value="{{ old('expire_date') }}" />
                                <div class="input-group-append" data-target="#reservationdate"
                                    data-toggle="datetimepicker">
                                    <div class="input-group-text"><i class="fa fa-calendar"></i></div>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3 col-md-12">
                            <div class="form-switch px-4">
                                <input type="hidden" name="status" value="0">
                                <input class="form-check-input" type="checkbox" name="status" id="active"
                                    value="1" checked>
                                <label class="form-check-label" for="active">
                                    Active
                                </label>
                            </div>
                        </div>
                    </div>

                    @include('backend.products.partials.unit-prices')

                    @if (currentUserBusiness()->hasPermission('product_variation'))
                        @include('backend.products._variations', ['mode' => 'create'])
                    @endif

                    {{-- ========== ACCESSORIES SECTION ========== --}}
                    <div class="card border mt-3">
                        <div class="card-header bg-light d-flex align-items-center justify-content-between">
                            <strong><i class="fas fa-puzzle-piece mr-2"></i> Accessories (Sub-Products)</strong>
                            <button type="button" class="btn btn-sm action-button" id="addAccessoryRow">
                                <i class="fas fa-plus"></i> Add Accessory
                            </button>
                        </div>
                        <div class="card-body">
                            <p class="text-muted small">When this product is added to the cart, these sub-products will be
                                automatically included.</p>
                            <table class="table table-bordered table-sm" id="accessoriesTable">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Sub-Product</th>
                                        <th style="width:140px">Default Qty</th>
                                        <th style="width:60px"></th>
                                    </tr>
                                </thead>
                                <tbody id="accessoryRows">
                                    {{-- dynamic rows added via JS --}}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="row mt-3">
                        <div class="col-md-6">
                            <button type="submit" class="btn action-button">Create</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('style')
    <style>
        .select2-container--default .select2-selection--single {
            height: calc(1.5em + 0.75rem + 2px) !important;
        }
    </style>
@endpush
@push('script')
    <script src="{{ asset('js/image-field.js') }}"></script>
    <script>
        var fbrIntegrationEnabled = @json($fbrIntegration);
    </script>
    <script>
        $(function() {
            //Date picker
            $('#reservationdate').datetimepicker({
                format: 'YYYY-MM-DD'
            });
        })


        $(document).ready(function() {
            // Initialize Select2 Elements
            if (fbrIntegrationEnabled) {
                $('.select2').select2();

                $('#hsCode').on('change', function() {
                    var selectedHsCode = $(this).val();
                    $.ajax({
                        url: "{{ route('backend.admin.products.hsCode-desc', ':hs_code') }}"
                            .replace(
                                ':hs_code', selectedHsCode),
                        type: 'GET',
                        dataType: 'json',
                        success: function(response) {

                            // Description set
                            $('#description').val(response.description);

                            // Clear previous UOM options (optional but recommended)
                            $('#uom').empty();

                            // Loop through all UOM records
                            $.each(response.uom, function(index, uom) {
                                let option = new Option(
                                    uom.description, // text
                                    uom.description, // value (better to use ID)
                                    false,
                                    false
                                );
                                $('#uom').append(option);
                            });

                            // Refresh Select2
                            $('#uom').trigger('change');
                        },

                    });
                });



                let saleData = [];
                let sroData = [];
                let sroItemData = [];

                // ===============================
                //  Sale Type → Rate of Tax
                // ===============================
                $('#sale_type').on('change', function() {

                    let sale_type = $(this).val();

                    // Reset all dependents
                    $('#rate_of_tax').empty().append('<option value="">Select Sale Tax</option>');
                    $('#rate_of_tax_id').val('');

                    $('#sro_schedule').empty().append('<option value="">Select SRO Schedule</option>');
                    $('#sro_schedule_id').val('');

                    $('#sro_item').empty().append('<option value="">Select SRO Item</option>');
                    $('#sro_item_id').val('');

                    saleData = [];
                    sroData = [];
                    sroItemData = [];

                    if (!sale_type) return;

                    $.ajax({
                        url: "{{ route('backend.admin.products.sale-type', ':sale_type') }}"
                            .replace(':sale_type', sale_type),
                        type: 'GET',
                        dataType: 'json',
                        success: function(response) {

                            saleData = response.sale_data || [];

                            saleData.forEach(function(item) {
                                $('#rate_of_tax').append(
                                    new Option(item.ratE_DESC, item.ratE_DESC)
                                );
                            });
                        }
                    });
                });


                function toggleRetailPrice() {
                    const saleType = ($('#sale_type').val() || '').trim().toLowerCase();
                    const isThirdSchedule = saleType === '3rd schedule goods';

                    if (isThirdSchedule) {
                        $('#retail_price_wrapper').show();
                        $('#fixed_notified_value_or_retail_price').prop('required', true);
                    } else {
                        $('#retail_price_wrapper').hide();
                        $('#fixed_notified_value_or_retail_price').prop('required', false).val('');
                    }
                }

                $('#sale_type').on('change', toggleRetailPrice);
                toggleRetailPrice(); // page load par (edit form ya validation error ke baad)

                // ===============================
                //  Rate of Tax → SRO Schedule
                // ===============================
                $('#rate_of_tax').on('change', function() {

                    let selectedDesc = $(this).val();

                    $('#sro_schedule').empty().append('<option value="">Select SRO Schedule</option>');
                    $('#sro_schedule_id').val('');

                    $('#sro_item').empty().append('<option value="">Select SRO Item</option>');
                    $('#sro_item_id').val('');

                    sroData = [];
                    sroItemData = [];

                    let selectedItem = saleData.find(
                        item => item.ratE_DESC === selectedDesc
                    );

                    if (!selectedItem) {
                        $('#rate_of_tax_id').val('');
                        return;
                    }

                    $('#rate_of_tax_id').val(selectedItem.ratE_ID);

                    $.ajax({
                        url: "{{ route('backend.admin.products.sro-schedule', ':rate_tax_id') }}"
                            .replace(':rate_tax_id', selectedItem.ratE_ID),
                        type: 'GET',
                        dataType: 'json',
                        success: function(response) {

                            sroData = response.sro_data || [];

                            sroData.forEach(function(item) {
                                $('#sro_schedule').append(
                                    new Option(item.srO_DESC, item.srO_DESC)
                                );
                            });
                        }
                    });
                });

                // ===============================
                //  SRO Schedule → SRO Item
                // ===============================
                $('#sro_schedule').on('change', function() {

                    let selectedDesc = $(this).val();

                    $('#sro_item').empty().append('<option value="">Select SRO Item</option>');
                    $('#sro_item_id').val('');
                    sroItemData = [];

                    let selectedItem = sroData.find(
                        item => item.srO_DESC === selectedDesc
                    );

                    if (!selectedItem) {
                        $('#sro_schedule_id').val('');
                        return;
                    }

                    $('#sro_schedule_id').val(selectedItem.srO_ID);

                    $.ajax({
                        url: "{{ route('backend.admin.products.sro-Items-details', ':sro_schedule_id') }}"
                            .replace(':sro_schedule_id', selectedItem.srO_ID),
                        type: 'GET',
                        dataType: 'json',
                        success: function(response) {
                            console.log(response);
                            sroItemData = Array.isArray(response.sro_data) ?
                                response.sro_data :
                                (response.sro_data?.data || []);

                            $('#sro_item').empty().append(
                                '<option value="">Select SRO Item</option>');
                            $('#sro_item_id').val('');

                            sroItemData.forEach(function(item) {
                                $('#sro_item').append(
                                    new Option(item.srO_ITEM_DESC, item
                                        .srO_ITEM_DESC)
                                );
                            });
                        }
                    });
                });

                // ===============================
                // SRO Item → set hidden ID
                // ===============================
                $('#sro_item').on('change', function() {

                    let selectedDesc = $(this).val();

                    let selectedItem = sroItemData.find(
                        item => item.srO_ITEM_DESC === selectedDesc
                    );

                    if (selectedItem) {
                        $('#sro_item_id').val(selectedItem.srO_ITEM_ID);
                    } else {
                        $('#sro_item_id').val('');
                    }
                });

            }
            // ===============================
            // ACCESSORIES builder
            // ===============================
            const allProducts = @json($allProducts);

            function buildProductOptions(selectedId) {
                let opts = '<option value="">-- Select Product --</option>';
                allProducts.forEach(function(p) {
                    opts +=
                        `<option value="${p.id}" ${p.id == selectedId ? 'selected' : ''}>${p.name}</option>`;
                });
                return opts;
            }

            function addAccessoryRow(selectedId, qty) {
                const row = `
            <tr class="accessory-row">
                <td>
                    <select class="form-control form-control-sm accessory-product-select select2-acc">
                        ${buildProductOptions(selectedId)}
                    </select>
                </td>
                <td>
                    <input type="number" class="form-control form-control-sm accessory-qty" 
                           min="1" step="0.01" value="${qty || 1}">
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-danger remove-accessory">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>`;
                $('#accessoryRows').append(row);
                // Init select2 on the new dropdown
                $('#accessoryRows .accessory-product-select').last().select2({
                    width: '100%'
                });
            }

            $('#addAccessoryRow').on('click', function() {
                addAccessoryRow(null, 1);
            });

            $(document).on('click', '.remove-accessory', function() {
                $(this).closest('tr').remove();
            });

            // Before form submit: build hidden inputs from rows
            $('form.accountForm').on('submit', function() {
                // Remove stale hidden inputs
                $(this).find('input[name^="accessories"]').remove();
                $('#accessoryRows tr.accessory-row').each(function() {
                    const pid = $(this).find('.accessory-product-select').val();
                    const qty = $(this).find('.accessory-qty').val();
                    if (pid) {
                        $('<input>').attr({
                            type: 'hidden',
                            name: `accessories[${pid}]`,
                            value: qty || 1
                        }).appendTo('form.accountForm');
                    }
                });
            });

        })
    </script>
@endpush
