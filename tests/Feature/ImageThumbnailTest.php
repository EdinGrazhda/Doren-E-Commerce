<?php

use App\Actions\Images\ImageThumbnail;
use App\Actions\Images\StoreOptimizedImage;
use App\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('public');
});

function storedImage(string $path, int $width = 1200, int $height = 1500): string
{
    Storage::disk('public')->put($path, UploadedFile::fake()->image('photo.png', $width, $height)->getContent());

    return Storage::disk('public')->url($path);
}

test('uploads get a card and a row thumbnail', function () {
    $url = app(StoreOptimizedImage::class)->handle(UploadedFile::fake()->image('photo.jpg', 1200, 1500), 'products');
    $name = pathinfo($url, PATHINFO_FILENAME);

    foreach ([ImageThumbnail::CardWidth, ImageThumbnail::RowWidth] as $width) {
        $path = "thumbnails/{$width}/products/{$name}.webp";
        Storage::disk('public')->assertExists($path);
        $size = getimagesizefromstring(Storage::disk('public')->get($path));

        expect($size[0])->toBe($width)
            ->and($size['mime'])->toBe('image/webp')
            ->and(app(ImageThumbnail::class)->url($url, $width))->toBe(Storage::disk('public')->url($path));
    }
});

test('images are never enlarged', function () {
    storedImage('products/small.png', 100, 120);

    app(ImageThumbnail::class)->generate('products/small.png');

    expect(getimagesizefromstring(Storage::disk('public')->get('thumbnails/640/products/small.webp'))[0])->toBe(100);
});

test('images without a thumbnail keep their original address', function (?string $url) {
    expect(app(ImageThumbnail::class)->url($url, ImageThumbnail::CardWidth))->toBe($url);
})->with([
    'none' => [null],
    'external' => ['https://images.example.test/storage/products/a.webp'],
    'site asset' => ['/Images/logo.webp'],
    'not generated yet' => ['/storage/products/missing.webp'],
    'path traversal' => ['/storage/../../.env'],
]);

test('the command creates missing thumbnails and survives broken files', function () {
    $url = storedImage('products/existing.png');
    storedImage('product-variants/variant.png');
    Storage::disk('public')->put('products/broken.webp', 'not an image');

    $this->artisan('images:thumbnails')->expectsOutputToContain('Created 2')->assertSuccessful();
    $this->artisan('images:thumbnails')->expectsOutputToContain('Created 0')->assertSuccessful();

    expect(app(ImageThumbnail::class)->url($url, ImageThumbnail::RowWidth))->toContain('/thumbnails/160/products/existing.webp');
    Storage::disk('public')->assertExists('products/existing.png');
});

test('the storefront lists thumbnails and keeps the original image', function () {
    $url = storedImage('products/shirt.png');
    app(ImageThumbnail::class)->generate('products/shirt.png');
    $category = ProductCategory::factory()->create(['is_visible' => true]);
    $products = Product::factory()->count(2)->for($category, 'category')->create(['primary_image_url' => $url, 'is_active' => true]);
    $thumbnail = Storage::disk('public')->url('thumbnails/640/products/shirt.webp');

    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->where('newInProducts.data.0.image_url', $url)
        ->where('newInProducts.data.0.thumbnail_url', $thumbnail)
        ->where('categories.0.thumbnail_url', $thumbnail));

    $this->get(route('products.show', $products->first()))->assertInertia(fn (Assert $page) => $page
        ->where('product.image_url', $url)
        ->where('relatedProducts.0.thumbnail_url', $thumbnail));
});

test('the inventory screens use row thumbnails', function () {
    $url = storedImage('product-variants/shirt.png');
    app(ImageThumbnail::class)->generate('product-variants/shirt.png');
    $variant = ProductVariant::factory()->create(['image_url' => $url]);
    InventoryMovement::factory()->sold()->for($variant, 'variant')->create();
    $thumbnail = Storage::disk('public')->url('thumbnails/160/product-variants/shirt.webp');

    $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('api.admin.inventory.index', ['type' => InventoryMovementType::Sold->value]))
        ->assertJsonPath('data.movements.data.0.image_url', $thumbnail)
        ->assertJsonPath('data.variants.data.0.thumbnail_url', $thumbnail);
});
