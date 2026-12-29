<?php

use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\AuditSeoPages;
use App\Services\SeoMetadata;
use Illuminate\Support\Facades\Http;

function productTags(array $attributes = []): string
{
    return implode("\n", app(SeoMetadata::class)->forProduct([
        'name' => 'Maica Polo', 'slug' => 'polo', 'sku' => null, 'description' => null, 'currency' => 'EUR',
        'price_cents' => 1500, 'is_in_stock' => true, 'image_url' => null, 'category' => null, ...$attributes,
    ]));
}

test('product data leaves out a missing sku', function () {
    expect(productTags())->not->toContain('"sku"')
        ->and(productTags(['sku' => 'DRN-1']))->toContain('"sku":"DRN-1"');
});

test('product descriptions are one clean line that fits a search result', function () {
    $tags = productTags(['description' => "Triko elegante ✨\n\nMaterial  cilësor. ".str_repeat('fjalë ', 60)]);
    preg_match('/name="description" content="([^"]*)"/', $tags, $match);

    expect($match[1])->toStartWith('Triko elegante ✨ Material cilësor.')
        ->not->toContain("\n")
        ->and(mb_strlen($match[1]))->toBeLessThanOrEqual(160);
});

test('indexable pages allow large image previews and private ones stay out of search', function () {
    ProductCategory::factory()->create(['is_visible' => true]);

    $this->get(route('home'))->assertSee('content="index,follow,max-image-preview:large"', false)
        ->assertSee('https:\/\/www.instagram.com\/doren.ks\/', false);
    $this->get(route('cart'))->assertSee('content="noindex,follow"', false);
});

test('the sitemap says when a product last changed', function () {
    $category = ProductCategory::factory()->create(['is_visible' => true]);
    $product = Product::factory()->for($category, 'category')->create(['is_active' => true]);
    Product::query()->whereKey($product->id)->toBase()->update(['updated_at' => '2026-11-05 10:00:00']);

    $xml = simplexml_load_string($this->get(route('sitemap'))->streamedContent());
    $entry = collect(iterator_to_array($xml->url, false))->first(fn ($url) => str_contains((string) $url->loc, '/products/'));

    expect((string) $entry->lastmod)->toBe('2026-11-05T10:00:00+00:00');
});

test('the page audit reports broken, hidden and empty public pages', function () {
    config(['seo.canonical_url' => 'https://shop.example.test']);
    $category = ProductCategory::factory()->create(['is_visible' => true]);
    Product::factory()->for($category, 'category')->create(['slug' => 'broken', 'is_active' => true]);
    Http::preventStrayRequests();
    $page = fn (string $path, string $robots = 'index,follow', string $body = '<h1>Doren</h1>') => Http::response(
        "<meta name=\"robots\" content=\"{$robots}\"><link rel=\"canonical\" href=\"https://shop.example.test{$path}\">{$body}",
    );
    Http::fake([
        'https://shop.example.test/' => $page('/'),
        'https://shop.example.test/robots.txt' => Http::response("User-agent: *\nDisallow: /\n"),
        'https://shop.example.test/sitemap.xml' => Http::response('oops', 500),
        'https://shop.example.test/collections/*' => $page("/collections/{$category->slug}", 'noindex,follow', ''),
        'https://shop.example.test/products/broken' => Http::response('', 500),
    ]);

    $codes = array_column(app(AuditSeoPages::class)->run(), 'code');

    expect($codes)->toEqualCanonicalizing(['robots_blocks_site', 'sitemap_unavailable', 'page_noindex', 'page_heading_missing', 'page_unavailable']);
});

test('the page audit never leaves the public site', function (string $origin) {
    config(['seo.canonical_url' => $origin]);
    Http::fake();

    expect(app(AuditSeoPages::class)->run())->toBe([]);
    Http::assertNothingSent();
})->with(['http://127.0.0.1', 'http://localhost', 'https://169.254.169.254', 'https://10.0.0.5', 'https://user:pass@shop.example.test', 'https://user@shop.example.test', 'file:///etc/passwd']);

test('the home page title uses the main albanian keyword', function () {
    $this->get(route('home'))->assertSee('Butik për Meshkuj në Prizren | Doren Menswear</title>', false);
});

test('collection titles use the phrases people search for', function (string $slug, string $title) {
    $category = ProductCategory::factory()->create(['name' => 'Emri', 'slug' => $slug, 'is_visible' => true]);

    $this->get(route('collections.show', $category))->assertSee($title.'</title>', false);
})->with([
    ['t-shirts', 'Bluza dhe Maica për Meshkuj | Doren Prizren'],
    ['shirts', 'Këmisha për Meshkuj | Doren Prizren'],
    ['sweaters', 'Xhemper dhe Triko për Meshkuj | Doren Prizren'],
    ['jackets', 'Jakne dhe Xhaketa për Meshkuj | Doren Prizren'],
    ['jeans', 'Xhinse për Meshkuj | Doren Prizren'],
    ['a-new-collection', 'Emri për Meshkuj | Doren Prizren'],
]);
