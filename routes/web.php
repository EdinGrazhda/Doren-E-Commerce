<?php

use App\Http\Controllers\Admin\AccessControlController;
use App\Http\Controllers\Admin\CampaignController as AdminCampaignController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\InventoryController as AdminInventoryController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductCategoryController as AdminProductCategoryController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\SalesController as AdminSalesController;
use App\Http\Controllers\Admin\SeoController as AdminSeoController;
use App\Http\Controllers\Admin\StorefrontBannerController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CartItemController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProductShowController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/collections/{category:slug}', HomeController::class)->name('collections.show');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/sitemaps/{section}/{page}.xml', [SitemapController::class, 'section'])
    ->where(['section' => 'home|collections|products', 'page' => '[1-9]\d*'])
    ->name('sitemap.section');
Route::get('/cart', CartController::class)->name('cart');
Route::post('/cart-items', [CartItemController::class, 'store'])->name('cart-items.store');
Route::delete('/cart-items/{variantId}', [CartItemController::class, 'destroy'])
    ->whereNumber('variantId')
    ->name('cart-items.destroy');
Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('/checkout/thank-you/{order:order_number}', [CheckoutController::class, 'thankYou'])
    ->name('checkout.thank-you');
// Without the session, so counting a visit can never overwrite the shopping bag.
Route::post('/visits', VisitController::class)
    ->withoutMiddleware('web')
    ->middleware('throttle:60,1')
    ->name('visits.store');
Route::get('/products/{product:slug}', ProductShowController::class)->name('products.show');

Route::middleware(['auth', 'verified', 'role:admin|employee'])
    ->prefix('dashboard')
    ->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');

        Route::resource('orders', AdminOrderController::class)->only(['index', 'show'])->middleware('permission:orders.read')->names('dashboard.orders');
        Route::resource('products', AdminProductController::class)->only('index')->middleware('permission:products.read')->names('dashboard.products');
        Route::get('/inventory', AdminInventoryController::class)->middleware('permission:inventory.read')->name('dashboard.inventory');
        Route::resource('categories', AdminProductCategoryController::class)
            ->only('index')->middleware('permission:categories.read')->names('dashboard.categories')
            ->parameters(['categories' => 'productCategory']);

        Route::get('/campaigns', AdminCampaignController::class)->middleware('permission:campaigns.read')->name('dashboard.campaigns.index');
        Route::get('/sales', AdminSalesController::class)->middleware('permission:sales.read')->name('dashboard.sales');
        Route::get('/seo', AdminSeoController::class)->middleware('permission:seo.read')->name('dashboard.seo.index');
        Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:customers.read')->name('dashboard.customers.index');
        Route::resource('banners', StorefrontBannerController::class)->only('index')->middleware('permission:banners.read')->names('dashboard.banners');
        Route::get('/access-control', AccessControlController::class)->middleware('permission:roles.read|permissions.read')->name('dashboard.access-control');
    });

require __DIR__.'/settings.php';
