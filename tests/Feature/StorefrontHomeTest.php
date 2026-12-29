<?php

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\StorefrontBanner;
use Database\Seeders\ProductCatalogSeeder;
use Database\Seeders\StorefrontBannerSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('storefront exposes Doren branding for shared links and installed apps', function () {
    $this->get(route('home'))
        ->assertSuccessful()
        ->assertSee('Butik për Meshkuj në Prizren | Doren Menswear</title>', false)
        ->assertSee('rel="canonical" href="'.route('home').'/"', false)
        ->assertSee('property="og:site_name" content="Doren Menswear"', false)
        ->assertSee('property="og:image" content="'.url('/social-preview.png').'"', false)
        ->assertSee('name="twitter:card" content="summary_large_image"', false)
        ->assertSee('rel="apple-touch-icon" href="/apple-touch-icon.png?v=doren"', false)
        ->assertSee('rel="manifest" href="/site.webmanifest"', false);

    $manifest = json_decode(file_get_contents(public_path('site.webmanifest')), true, 512, JSON_THROW_ON_ERROR);

    expect($manifest['name'])->toBe('Doren Menswear')
        ->and($manifest['short_name'])->toBe('Doren')
        ->and(getimagesize(public_path('icon-192.png'))[0])->toBe(192)
        ->and(getimagesize(public_path('icon-512.png'))[0])->toBe(512)
        ->and(getimagesize(public_path('apple-touch-icon.png'))[0])->toBe(180)
        ->and(getimagesize(public_path('social-preview.png'))[0])->toBe(1200);
});

test('visible collections have crawlable pages and distinct metadata', function () {
    $category = ProductCategory::factory()->create([
        'name' => 'Polos',
        'slug' => 'polos',
        'description' => 'Refined polo shirts for everyday wear.',
    ]);
    Product::factory()->for($category, 'category')->create();

    $this->get(route('collections.show', ['category' => $category->slug]))
        ->assertSuccessful()
        ->assertSee('Polos për Meshkuj | Doren Prizren</title>', false)
        ->assertSee('rel="canonical" href="'.route('collections.show', ['category' => $category->slug]).'"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('activeCategory.name', 'Polos')
            ->where('activeCategory.description', 'Refined polo shirts for everyday wear.')
            ->where('newInProducts.total', 1)
        );

    $this->get(route('home', ['category' => $category->slug]))
        ->assertSuccessful()
        ->assertSee('rel="canonical" href="'.route('collections.show', ['category' => $category->slug]).'"', false);

    $category->update(['is_visible' => false]);

    $this->get(route('collections.show', ['category' => $category->slug]))->assertNotFound();
});

test('catalog searches are excluded from indexing', function () {
    $this->get(route('home', ['search' => 'polo']))
        ->assertSuccessful()
        ->assertSee('name="robots" content="noindex,follow"', false);
});

test('storefront home renders real catalog data', function () {
    $this->seed([
        StorefrontBannerSeeder::class,
        ProductCatalogSeeder::class,
    ]);

    expect(Product::count())->toBe(24)
        ->and(ProductVariant::count())->toBe(276);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('banners.top.body', 'Complimentary shipping on orders over $150')
            ->where('banners.hero.0.title', 'Timeless style. Modern man.')
            ->where('banners.bottom.title', 'Elevated Essentials For Every Day')
            ->has('storefrontCategories', 4)
            ->where('storefrontCategories.0.name', 'Polos')
            ->where('storefrontCategories.1.name', 'Knitwear')
            ->where('storefrontCategories.2.name', 'Shirts')
            ->where('storefrontCategories.3.name', 'Trousers')
            ->has('categories', 4)
            ->has('categories.0', fn (Assert $page) => $page
                ->where('name', 'Polos')
                ->where('slug', 'polos')
                ->whereNot('image_url', null)
                ->etc()
            )
            ->where('newInProducts.current_page', 1)
            ->where('newInProducts.last_page', 2)
            ->where('newInProducts.per_page', 20)
            ->where('newInProducts.total', 24)
            ->has('newInProducts.data', 20)
            ->has('newInProducts.data.0', fn (Assert $page) => $page
                ->where('name', 'Pima Cotton Polo')
                ->where('price_cents', 8900)
                ->where('currency', 'EUR')
                ->whereNot('image_url', null)
                ->has('colors')
                ->etc()
            )
            ->has('bestSellerProducts', 6)
            ->where('bestSellerProducts.0.is_featured', true)
        );
});

test('storefront navigation uses visible categories in catalog order', function () {
    ProductCategory::factory()->create([
        'name' => 'Trousers',
        'slug' => 'trousers',
        'sort_order' => 20,
    ]);
    ProductCategory::factory()->create([
        'name' => 'Polos',
        'slug' => 'polos',
        'sort_order' => 10,
    ]);
    ProductCategory::factory()->create([
        'name' => 'Hidden',
        'slug' => 'hidden',
        'sort_order' => 5,
        'is_visible' => false,
    ]);

    $this->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('storefrontCategories', 2)
            ->where('storefrontCategories.0.name', 'Polos')
            ->where('storefrontCategories.0.slug', 'polos')
            ->where('storefrontCategories.1.name', 'Trousers')
            ->where('storefrontCategories.1.slug', 'trousers')
        );
});

test('empty Bluza collection has a bundled category image fallback', function () {
    ProductCategory::factory()->create([
        'name' => 'Bluza',
        'slug' => 'sweatshirts',
    ]);

    $this->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('categories.0.slug', 'sweatshirts')
            ->where('categories.0.image_url', null)
        );

    $image = public_path('Images/bluza-category.webp');

    expect(is_file($image))->toBeTrue()
        ->and(getimagesize($image)[0])->toBeGreaterThanOrEqual(900);
});

test('storefront navigation categories are available on product and cart pages', function () {
    $category = ProductCategory::factory()->create([
        'name' => 'Polos',
        'slug' => 'polos',
    ]);
    $product = Product::factory()->for($category, 'category')->create();

    foreach ([route('products.show', $product), route('cart')] as $url) {
        $this->get($url)
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->has('storefrontCategories', 1)
                ->where('storefrontCategories.0.name', 'Polos')
                ->where('storefrontCategories.0.slug', 'polos')
            );
    }
});

test('storefront home sends every active hero carousel slide and one fixed campaign per other position', function () {
    StorefrontBanner::factory()->create([
        'position' => 'hero',
        'title' => 'First Hero',
        'image_url' => '/storage/storefront-banners/first-hero.jpg',
        'sort_order' => 10,
    ]);

    StorefrontBanner::factory()->create([
        'position' => 'hero',
        'title' => 'Second Hero',
        'image_url' => '/storage/storefront-banners/second-hero.jpg',
        'sort_order' => 20,
    ]);

    StorefrontBanner::factory()->create([
        'position' => 'top',
        'body' => 'Primary announcement',
        'sort_order' => 10,
    ]);

    StorefrontBanner::factory()->create([
        'position' => 'top',
        'body' => 'Secondary announcement',
        'sort_order' => 20,
    ]);

    StorefrontBanner::factory()->create([
        'position' => 'bottom',
        'title' => 'Inactive Campaign',
        'is_active' => false,
        'sort_order' => 5,
    ]);

    StorefrontBanner::factory()->create([
        'position' => 'bottom',
        'title' => 'Active Campaign',
        'image_url' => '/storage/storefront-banners/active-campaign.jpg',
        'sort_order' => 10,
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->has('banners.hero', 2)
            ->where('banners.hero.0.title', 'First Hero')
            ->where('banners.hero.1.title', 'Second Hero')
            ->where('banners.top.body', 'Primary announcement')
            ->where('banners.bottom.title', 'Active Campaign')
        );
});

test('storefront home paginates the catalog after twenty products', function () {
    $this->seed([
        StorefrontBannerSeeder::class,
        ProductCatalogSeeder::class,
    ]);

    $this->get(route('home', ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('newInProducts.current_page', 2)
            ->where('newInProducts.last_page', 2)
            ->where('newInProducts.from', 21)
            ->where('newInProducts.to', 24)
            ->where('newInProducts.total', 24)
            ->has('newInProducts.data', 4)
        );
});

test('storefront catalog queries and payload stay bounded with one thousand products', function () {
    $category = ProductCategory::factory()->create();

    Product::factory()
        ->count(1000)
        ->for($category, 'category')
        ->create(['is_featured' => false]);

    $queryCount = 0;
    DB::listen(function () use (&$queryCount): void {
        $queryCount++;
    });

    $this->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('newInProducts.total', 1000)
            ->where('newInProducts.last_page', 50)
            ->has('newInProducts.data', 20)
            ->missing('newInProducts.data.0.description')
        );

    expect($queryCount)->toBeLessThanOrEqual(9);
});

test('storefront home filters products by category', function () {
    $this->seed([
        StorefrontBannerSeeder::class,
        ProductCatalogSeeder::class,
    ]);

    $this->get(route('home', ['category' => 'shirts']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('activeCategory.name', 'Shirts')
            ->where('activeCategory.slug', 'shirts')
            ->where('newInProducts.current_page', 1)
            ->where('newInProducts.total', 6)
            ->has('newInProducts.data', 6)
            ->where('newInProducts.data.0.name', 'Cotton Poplin Shirt')
            ->where('newInProducts.data.0.category.slug', 'shirts')
            ->has('bestSellerProducts', 3)
            ->where('bestSellerProducts.0.name', 'Cotton Poplin Shirt')
        );
});

test('storefront home searches active products by catalog text', function () {
    $category = ProductCategory::factory()->create();

    $matchingProduct = Product::factory()
        ->for($category, 'category')
        ->create([
            'name' => 'Midnight Merino Sweater',
            'sku' => 'DRN-MERINO-01',
            'description' => 'A finely knitted wardrobe essential.',
        ]);

    Product::factory()->for($category, 'category')->create([
        'name' => 'Cotton Oxford Shirt',
        'description' => 'A crisp everyday shirt.',
    ]);

    Product::factory()->for($category, 'category')->create([
        'name' => 'Archived Merino Cardigan',
        'is_active' => false,
    ]);

    $this->get(route('home', ['search' => '  merino  ']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('search', 'merino')
            ->where('newInProducts.total', 1)
            ->has('newInProducts.data', 1)
            ->where('newInProducts.data.0.id', $matchingProduct->id)
            ->where('newInProducts.data.0.name', 'Midnight Merino Sweater')
        );
});

test('collection pages list every visible category so shoppers can switch', function () {
    $categories = ProductCategory::factory()->count(6)->create();

    $this->get(route('collections.show', $categories->last()))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeCategory.slug', $categories->last()->slug)
            ->has('categories', 4)
            ->has('storefrontCategories', 6)
        );
});

test('a category without products still opens with an empty product list', function () {
    $category = ProductCategory::factory()->create();

    $this->get(route('collections.show', $category))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeCategory.slug', $category->slug)
            ->has('newInProducts.data', 0)
        );
});
