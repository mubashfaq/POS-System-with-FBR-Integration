<?php

use App\Http\Controllers\Backend\BusinessCustomFieldController;
use App\Http\Controllers\Backend\CurrencyController;
use App\Http\Controllers\Backend\ImportController;
use App\Http\Controllers\Backend\ImportGodownController;
use App\Http\Controllers\Backend\Pos\CartController;
use App\Http\Controllers\Backend\Pos\FbrReconciliationController;
use App\Http\Controllers\Backend\Pos\InvoiceTemplateController;
use App\Http\Controllers\Backend\Product\ProductController;
use App\Http\Controllers\Backend\Product\ProductLogController;
use App\Http\Controllers\Backend\Report\ReportController;
use App\Http\Controllers\Backend\SupplierController;
use App\Http\Controllers\CustomerController;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Backend\BusinessController;
use App\Http\Controllers\Backend\Product\CategoryController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\Backend\DashboardController;
use App\Http\Controllers\Backend\RolePermission\PermissionController;
use App\Http\Controllers\Backend\Pos\OrderController;
use App\Http\Controllers\Backend\Pos\OrderLogController;
use App\Http\Controllers\Backend\Product\BrandController;
use App\Http\Controllers\Backend\Product\PurchaseController;
use App\Http\Controllers\Backend\RolePermission\RoleController;
use App\Http\Controllers\Backend\Product\UnitController;
use App\Http\Controllers\Backend\Product\PackingController;
use App\Http\Controllers\Backend\UserManagementController;
use App\Http\Controllers\Backend\WebsiteSettingController;
use App\Http\Controllers\BulkFilerCheckController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\SubscriptionController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// ====================== FRONTEND ======================

// homepage
Route::get('/', function () {
    return view('frontend.index');
})->name('frontend.home');

Route::get('terms-conditions', function () {
    return view('frontend.terms_conditions');
})->name('frontend.terms-conditions');

Route::get('/plans', [PlanController::class, 'indexFront'])->name('plans.index');
Route::get('/filer/bulk-check',         [BulkFilerCheckController::class, 'index'])->name('filer.bulk.index');
Route::post('/filer/bulk-check',        [BulkFilerCheckController::class, 'checkBulk'])->name('filer.bulk.check');
Route::post('/filer/bulk-download',     [BulkFilerCheckController::class, 'downloadResult'])->name('filer.bulk.download');


//authentication
Route::match(['get', 'post'], 'login', [AuthController::class, 'login'])->name('login');
Route::match(['get', 'post'], '/super-admin/login', [AuthController::class, 'superAdminLogin'])->name('super-admin.login');

// login time business create or select

Route::get('/business-selection', [BusinessController::class, 'selection'])->name('business.selection');
Route::post('/create-business', [BusinessController::class, 'create'])->name('business.create');
Route::post('/select-business', [BusinessController::class, 'select'])->name('business.select');

Route::post('/switch-business', [BusinessController::class, 'switchBusiness'])->name('business.switch');

Route::get('logout', [AuthController::class, 'logout'])->name('logout');
Route::match(['post', 'get'], 'sign-up', [AuthController::class, 'register'])->name('signup');
// Route::match(['post', 'get'], 'sign-up', [AuthController::class, 'login'])->name('signup');
Route::match(['get', 'post'], 'forget-password', [AuthController::class, 'forgetPassword'])->name('forget.password');
Route::match(['get', 'post'], 'new-password', [AuthController::class, 'newPassword'])->name('new.password');
Route::match(['get', 'post'], 'password-reset', [AuthController::class, 'resetPassword'])->name('password.reset');
Route::get('resend-otp', [AuthController::class, 'resendOtp'])->name('resend.otp');

// google auth
Route::get('auth/google', [GoogleController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('auth/google/callback', [GoogleController::class, 'handleGoogleCallback'])->name('auth.google.handle.callback');

// ====================== /FRONTEND =====================

// ====================== BACKEND =======================
Route::post('/admin/set-customer-session', function(Request $request) {
    session(['customer_is_registered' => $request->is_registered]);
    return response()->json(['success' => true]);
})->middleware(['admin']);


Route::prefix('admin')->as('backend.admin.')->middleware(['admin', 'sanitize'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('products', ProductController::class);
    Route::resource('brands', BrandController::class);
    Route::resource('business', BusinessController::class)->middleware('current.business');
    Route::get('/imports/{id}/details', [ImportController::class, 'details'])->name('imports.details');
    Route::post('/settings/website/business',[BusinessController::class, 'showImport'])->name('settings.website.business.update');
    Route::get('imports/search-products', [ImportController::class, 'searchProducts'])->name('imports.search-products');
    Route::get('/api/exchange-rate', [ImportController::class, 'getExchangeRate'])->name('api.exchange-rate');
    Route::resource('imports', ImportController::class);

    Route::controller(ImportGodownController::class)->prefix('import-godown')->name('import-godown.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{godown}', 'update')->name('update');
        Route::delete('/{godown}', 'destroy')->name('destroy');
    });

    Route::controller(InvoiceTemplateController::class)->prefix('invoice-templates')->name('invoice-templates.')
        ->middleware('role:super_admin')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}/edit', 'edit')->name('edit');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
        });

    //  Subscription management
    Route::prefix('subscription')->name('subscription.')->group(function () {
    
        Route::get('/',             [SubscriptionController::class, 'index'])->name('index');
        Route::post('/',            [SubscriptionController::class, 'store'])->name('store');
        Route::middleware('subscription.status')->group(function () {
            Route::post('/change-plan', [SubscriptionController::class, 'changePlan'])->name('change-plan.update');
            Route::patch('/status', [SubscriptionController::class, 'updateStatus'])->name('update-status');
            Route::post('/cancel',      [SubscriptionController::class, 'cancel'])->name('cancel');
            Route::get('/cancelled',    [SubscriptionController::class, 'cancelled'])->name('cancelled');
            Route::get('/expired',      [SubscriptionController::class, 'expired'])->name('expired');
        });
    });
    // Plan CRUD
    Route::get('/plans/choose', [PlanController::class, 'choosePlan'])->name('plans.choose'); 
    Route::resource('plans', PlanController::class)->middleware('role:super_admin');
    // Extra actions (not covered by resource)
    Route::post('plans/{plan}/toggle',  [PlanController::class, 'toggle'])->name('plans.toggle')->middleware('role:super_admin');
    Route::post('plans/reorder',        [PlanController::class, 'reorder'])->name('plans.reorder')->middleware('role:super_admin');
    Route::resource('orders', OrderController::class);
    Route::post('orders/pdf-download', [OrderController::class, 'downloadPdf'])->name('orders.pdf-download');
    Route::post('orders/invoices-pdf-download', [OrderController::class, 'downloadInvoicesPdf'])->name('orders.invoices-pdf-download');
    Route::post('orders/receipts/pdf', [OrderController::class, 'downloadReceiptsPdf'])->name('orders.receipts.pdf');
    Route::post('/orders/cancel', [OrderController::class, 'cancelOrder'])->name('order.cancel');
    Route::resource('purchase', PurchaseController::class);
    Route::resource('suppliers', SupplierController::class);
    Route::get('customers/search', [CustomerController::class, 'search'])->name('customers.search');
    Route::resource('customers', CustomerController::class);
    Route::resource('products', ProductController::class);
    Route::get('import/purchase', [PurchaseController::class, 'importForm'])->name('purchase.import');
    Route::match(['get', 'post'], 'import/purchases', [PurchaseController::class, 'import'])->name('purchase.import.process');
    Route::get('products/hsCode-desc/{hs_code}', [ProductController::class, 'getDescription'])->name('products.hsCode-desc');
    Route::get('products/sale-type/{sale_type}', [ProductController::class, 'getSaleTypeId'])->name('products.sale-type');
    Route::get('products/sro-schedule/{rate_tax_id}', [ProductController::class, 'getSroSchedule'])->name('products.sro-schedule');
    Route::get('products/sro-Items-details/{sro_schedule_id}', [ProductController::class, 'getSroItemDetail'])->name('products.sro-Items-details');
    Route::post('products/update-stock-setting', [ProductController::class, 'updateStockSetting'])->name('products.update-stock-setting');

    // Get Customer is register or unregister
    Route::post('customers/is-registered/{cnic}', [CustomerController::class, 'isRegisteredCustomer'])->name('customers.is-registered');

    Route::get('order/logs', [OrderLogController::class, 'index'])->name('order-logs.index');
    Route::get('product/logs', [ProductLogController::class, 'index'])->name('product-logs.index');

    Route::resource('units', UnitController::class);
    Route::get('packings/{packing}/levels', [PackingController::class, 'levels'])->name('packings.levels');
    Route::resource('packings', PackingController::class)->middleware('role:super_admin');
    Route::resource('currencies', CurrencyController::class)->middleware('role:super_admin');
    Route::match(['get', 'post'], 'import/products', [ProductController::class,'import'])->name('products.import');
    Route::get('currencies/default/{id}', [CurrencyController::class, 'setDefault'])->name('currencies.setDefault');
    Route::get('customers/orders/{id}', [CustomerController::class, 'orders'])->name('customers.orders');
    Route::post('select-customer/{id}', [CustomerController::class, 'selectCustomer'])->name('select-customer');
    Route::get('purchase/products/{id}', [PurchaseController::class, 'purchaseProducts'])->name('purchase.products');
    Route::get('orders/invoice/{id}', [OrderController::class,'invoice'])->name('orders.invoice');
    Route::get('orders/pos-invoice-digital/{id}', [OrderController::class,'invoice'])->name('orders.pos-invoice-digital');
    Route::get('orders/pos-invoice/{id}', [OrderController::class, 'posInvoice'])->name('orders.pos-invoice');
    Route::get('orders/pos-receipt-digital/{id}', [OrderController::class, 'posInvoiceDigital'])->name('orders.pos-receipt-digital');
    Route::get('orders/{id}/customer-tax-invoice', [OrderController::class, 'customerTaxInvoice'])->name('orders.customer-tax-invoice');
    Route::get('orders/transactions/{id}', [OrderController::class, 'transactions'])->name('orders.transactions');
    Route::match(['get', 'post'], 'orders/due/collection/{id}', [OrderController::class, 'collection'])->name('due.collection');
    Route::match(['get', 'post'], 'orders/due/collection/{id}/advance-tax', [OrderController::class, 'collectionAdvanceTax'])->name('due.collection.advance-tax');
    Route::get('collection/invoice/{id}', [OrderController::class, 'collectionInvoice'])->name('collectionInvoice');
    Route::resource('categories', CategoryController::class);
    Route::get('/fbr-reconciliation', [FbrReconciliationController::class, 'index'])->name('fbr.reconciliation.index');
    Route::post('/fbr-reconciliation/compare', [FbrReconciliationController::class, 'compare'])->name('fbr.reconciliation.compare');
    //start report

    Route::get('/sale/summery', [ReportController::class, 'saleSummery'])->name('sale.summery');
    Route::get('/sale/report', [ReportController::class, 'saleReport'])->name('sale.report');
    // ->middleware('feature:reports');
    Route::get('/inventory/report', [ReportController::class, 'inventoryReport'])->name('inventory.report');
    //end report
    
    // start pos
    Route::controller(CartController::class)->group(function () {

        Route::get('/get/products', 'getProducts')->name('getProducts');
        Route::get('/cart/quantity-validation', 'getQuantityValidation')->name('getQuantityValidation');
        Route::get('/product/{id}/batches/{variationId?}', 'getBatches')->name('product.batches');
            
        Route::middleware(['auth', 'business.type:pos,both'])->group(function () {
            Route::get('/cart', 'index')->name('cart.index');
            Route::get('/cart/data', 'getCart')->name('cart.data');
        });

        Route::middleware(['auth', 'business.type:pral'])->group(function () {
            Route::get('/pra/cart', 'index')->name('cart.pral');
            Route::get('/pra/cart/data', 'getCart')->name('cart.pral.data');
        });
        
        Route::middleware(['auth', 'business.type:digital,both'])->group(function () {
            Route::get('/digitalCart', 'digitalInvoice')->name('cart.digitalInvoice');
            Route::get('/digitalCartNew', 'digitalInvoice')->name('cart.digitalInvoiceNew');
            Route::get('/digitalCart/data', 'getdigitalInvoiceCart')->name('cart.digitalInvoice.data');
        });
            
        Route::post('/cart', 'store')->name('cart.store');
        Route::post('/cartNewDigital', 'storeNewDigital')->name('cart.storeNewDigital');

        Route::put('/cart/update-quantity', 'updateQuantity');
        Route::put('/cart/update-price', 'updatePrice');
        Route::put('/cart/set-unit', 'setUnit')->name('cart.setUnit');
        Route::put('/cart/update-custom-fields', 'updateCustomFields');

        Route::put('/cart/increment', 'increment');
        Route::put('/cart/decrement', 'decrement');
        Route::put('/cart/delete', 'delete');
        Route::put('/cart/empty', 'empty');
    });
    
        Route::put('/order/create', [OrderController::class, 'store'])->middleware('plan.limit:invoice,pos_invoice');
        Route::post('/pos-orders/{orderId}/submit', [OrderController::class, 'submitPOSOrder'])->name('orders.submit-pos');
        Route::put('/pra/order/create', [OrderController::class, 'store'])->middleware('plan.limit:invoice,pos_invoice');
        Route::post('/pral-orders/{orderId}/submit', [OrderController::class, 'submitPRALOrder'])->name('orders.submit-pral');
        Route::put('/order/createDigital', [OrderController::class, 'storeDigital'])->middleware('plan.limit:invoice,digital_invoice');
        Route::post('/digital-orders/{orderId}/submit', [OrderController::class, 'submitDigitalOrder'])->name('orders.submit-digital');
        Route::get('orders/fbr-status/{id}', [OrderController::class, 'fbrStatus'])->name('orders.fbr-status');
        Route::post('/orders/{order}/custom-invoice', [OrderController::class, 'updateCustomInvoice'])->name('orders.custom-invoice');
    Route::prefix('business-custom-fields')->controller(BusinessCustomFieldController::class)->group(function () {
        Route::get('/', 'index')->name('business-custom-fields.index');
        Route::post('/', 'store')->name('business-custom-fields.store');
        Route::delete('/{id}', 'destroy')->name('business-custom-fields.destroy');
        Route::put('/{id}/toggle', 'toggleActive')->name('business-custom-fields.toggle');
    });
    Route::get('/get/customers',[CustomerController::class,'getCustomers']);
    Route::post('/create/customers', [CustomerController::class, 'store']);
    //end pos
    Route::get('/get/product-form-data', [ProductController::class, 'getFormData'])->name('products.formData');
    Route::post('/create/ajax-product', [ProductController::class, 'storeAjax'])->name('products.storeAjax');
    Route::get('profile', [DashboardController::class, 'profile'])->name('profile');
    Route::post('profile/update', [AuthController::class, 'update'])->name('profile.update');

    // user management
    Route::prefix('users')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->name('users');
        Route::get('suspend/{id}/{status}', [UserManagementController::class, 'suspend'])->name('user.suspend');
        Route::match(['get', 'post'], 'create', [UserManagementController::class, 'create'])->name('user.create')->middleware('plan.limit:user');
        Route::match(['get', 'post'], 'edit/{id}', [UserManagementController::class, 'edit'])->name('user.edit');
        Route::get('delete/{id}', [UserManagementController::class, 'delete'])->name('user.delete');
    });

    // settings
    Route::prefix('settings')->group(function () {
        // website settings
        Route::prefix('website')->group(function () {
            Route::controller(WebsiteSettingController::class)->prefix('general')->group(function () {
                
                Route::get('/', 'websiteGeneral')->name('settings.website.general')->middleware('role:super_admin');
                Route::post('update-info', 'websiteInfoUpdate')->name('settings.website.info.update');
                Route::post('update-contacts', 'websiteContactsUpdate')->name('settings.website.contacts.update');
                Route::post('update-social-links', 'websiteSocialLinkUpdate')->name('settings.website.social.link.update');
                Route::post('update-style-settings', 'websiteStyleSettingsUpdate')->name('settings.website.style.settings.update');
                Route::post('update-custom-css', 'websiteCustomCssUpdate')->name('settings.website.custom.css.update');
                Route::post('update-notification-settings', 'websiteNotificationSettingsUpdate')->name('settings.website.notification.settings.update');
                Route::post('update-website-status', 'websiteStatusUpdate')->name('settings.website.status.update');
                Route::post('update-invoice-settings', 'websiteInvoiceUpdate')->name('settings.website.invoice.update');
                Route::post('update-fbr-tokens', 'websiteFbrTokenUpdate')->name('settings.website.fbr.token.update');
                Route::post('website-cart-settings', 'updateCartSettings')->name('settings.website.cart.update');

                Route::post('/website/invoice/update', [WebsiteSettingController::class, 'websiteInvoiceUpdate'])
                ->name('backend.admin.settings.website.invoice.update');
            });

            Route::controller(RoleController::class)->prefix('roles')->group(function () {
                Route::get('/', 'index')->name('roles');
                Route::post('create', 'store')->name('roles.create');
                Route::get('show/{id}', 'show')->name('roles.show');
                Route::put('update/{id}', 'update')->name('roles.update');
                Route::get('delete/{id}', 'destroy')->name('roles.delete');
                Route::post('role-permission/{id}', 'updatePermission')->name('update.role-permissions');
                Route::get('role-wise-permissions/{id?}', 'roleWisePermissions')->name('role-wise-permissions');
            });

            Route::controller(PermissionController::class)->prefix('permissions')->group(function () {
                Route::get('/', 'index')->name('permissions');
                Route::post('create', 'store')->name('permissions.store');
                // Route::get('show/{id}', 'show')->name('roles.show');
                Route::put('update/{id}', 'update')->name('permissions.update');
                Route::get('delete/{id}', 'destroy')->name('permissions.delete');
            });
        });
    });
});

// ====================== /BACKEND ======================

Route::get('clear-all', function () {
    Artisan::call('optimize:clear');
    return redirect()->back();
});

Route::get('storage-link', function () {
    Artisan::call('storage:link');
    return redirect()->back();
});

Route::get('test', [TestController::class, 'test'])->name('test');
