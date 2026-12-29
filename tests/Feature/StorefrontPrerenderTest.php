<?php

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;

test('collection pages contain their heading, text and product links before scripts run', function () {
    $category = ProductCategory::factory()->create(['name' => 'Këmisha', 'slug' => 'shirts', 'description' => 'Këmisha për meshkuj', 'is_visible' => true]);
    $product = Product::factory()->for($category, 'category')->create(['name' => 'Këmisha <b>Heartford</b>', 'price_cents' => 2500, 'currency' => 'EUR', 'is_active' => true]);

    $this->get(route('collections.show', $category))
        ->assertSuccessful()
        ->assertSee('<h1', false)
        ->assertSee('Këmisha për meshkuj</p>', false)
        ->assertSee('href="'.route('products.show', $product).'"', false)
        ->assertSee('Këmisha &lt;b&gt;Heartford&lt;/b&gt;', false)
        ->assertDontSee('<b>Heartford</b></', false)
        ->assertSee('€25.00');
});

test('paginated listings link to the next and previous page', function () {
    $category = ProductCategory::factory()->create(['is_visible' => true]);
    Product::factory()->count(21)->for($category, 'category')->create(['is_active' => true]);

    $this->get(route('home'))->assertSee('rel="next"', false)->assertDontSee('rel="prev"', false);
    $this->get(route('home', ['page' => 2]))->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
});

test('product pages contain their facts and related links before scripts run', function () {
    $category = ProductCategory::factory()->create(['name' => 'Maica', 'is_visible' => true]);
    [$product, $related] = Product::factory()->count(2)->for($category, 'category')->create(['price_cents' => 1500, 'currency' => 'EUR', 'is_active' => true]);
    ProductVariant::factory()->for($product)->create(['size' => 'XL', 'color_name' => 'White', 'stock_quantity' => 3]);

    $response = $this->get(route('products.show', $product))
        ->assertSuccessful()
        ->assertSee('€15.00')
        ->assertSee('White')
        ->assertSee('href="'.route('collections.show', $category).'"', false)
        ->assertSee('href="'.route('products.show', $related).'"', false);

    expect(substr_count($response->getContent(), '<h1'))->toBe(1);
});

test('private pages are not prerendered', function () {
    $this->get(route('cart'))->assertSuccessful()->assertSee('<div id="app"></div>', false);
});
