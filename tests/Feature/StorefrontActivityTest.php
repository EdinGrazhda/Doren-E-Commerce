<?php

use App\Models\CrawlerVisit;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StorefrontVisit;
use App\Models\User;
use App\Services\StorefrontActivity;
use Spatie\Permission\Models\Permission;

const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/143.0 Safari/537.36';
const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

function recordVisit(array $data, string $ip = '203.0.113.5', string $agent = BROWSER)
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->withHeaders(['User-Agent' => $agent])
        ->postJson(route('visits.store'), $data);
}

test('page views are counted per visitor without storing who they are', function () {
    $product = Product::factory()->create(['slug' => 'polo', 'is_active' => true]);

    recordVisit(['path' => '/', 'entry' => true, 'referrer' => 'https://www.google.com/'])->assertNoContent();
    recordVisit(['path' => '/', 'entry' => false])->assertNoContent();
    recordVisit(['path' => '/products/polo', 'entry' => false])->assertNoContent();
    recordVisit(['path' => '/', 'entry' => true], '203.0.113.6')->assertNoContent();

    $home = StorefrontVisit::query()->where('path', '/')->orderBy('id')->get();
    expect($home)->toHaveCount(2)
        ->and($home[0]->views)->toBe(2)
        ->and($home[0]->source)->toBe('Google')
        ->and($home[1]->source)->toBe('Direct')
        ->and(StorefrontVisit::query()->where('path', '/products/polo')->sole()->source)->toBeNull()
        ->and(StorefrontVisit::query()->distinct()->count('visitor_hash'))->toBe(2)
        ->and(json_encode(StorefrontVisit::all()->makeVisible('visitor_hash')))->not->toContain('203.0.113', 'Mozilla');
});

test('the same person cannot be followed from one day to the next', function () {
    recordVisit(['path' => '/', 'entry' => true]);
    $this->travel(1)->days();
    recordVisit(['path' => '/', 'entry' => true]);

    expect(StorefrontVisit::query()->distinct()->count('visitor_hash'))->toBe(2);
});

test('sources are named and never contain the full address', function (?string $referrer, ?string $source) {
    recordVisit(['path' => '/', 'entry' => true, 'referrer' => $referrer])->assertNoContent();

    expect(StorefrontVisit::sole()->source)->toBe($source);
})->with([
    ['https://l.instagram.com/?u=secret', 'Instagram'],
    ['https://m.facebook.com/', 'Facebook'],
    ['https://www.google.al/', 'Google'],
    ['https://chatgpt.com/', 'ChatGPT'],
    ['https://www.example.org/page?token=secret', 'example.org'],
    ['https://notgoogle.com.evil.test/', 'notgoogle.com.evil.test'],
    ['http://localhost/cart', null],
    ['not a url', 'Direct'],
]);

test('unknown pages, private pages, robots and other sites are not counted', function () {
    foreach (['/products/missing', '/dashboard', '/checkout/thank-you/DRN-1', '/../etc', '/collections/missing'] as $path) {
        recordVisit(['path' => $path, 'entry' => true])->assertNoContent();
    }
    recordVisit(['path' => '/', 'entry' => true], agent: GOOGLEBOT)->assertNoContent();
    recordVisit(['path' => ['/']])->assertUnprocessable();
    $this->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'User-Agent' => BROWSER])
        ->postJson(route('visits.store'), ['path' => '/', 'entry' => true])->assertForbidden();

    expect(StorefrontVisit::count())->toBe(0);
});

test('counting a visit does not touch the shopping session', function () {
    $middleware = app('router')->gatherRouteMiddleware(app('router')->getRoutes()->getByName('visits.store'));

    expect(implode(' ', $middleware))->not->toContain('StartSession')->toContain('ThrottleRequests');
});

test('search engine and ai robots are counted on public pages only', function () {
    $category = ProductCategory::factory()->create(['is_visible' => true]);
    Product::factory()->for($category, 'category')->create(['is_active' => true]);

    $this->withHeaders(['User-Agent' => GOOGLEBOT]);
    $this->get(route('home'))->assertOk();
    $this->get(route('home', ['page' => 1]))->assertOk();
    $this->get(route('cart'))->assertOk();
    $this->get('/products/missing')->assertNotFound();
    $this->withHeaders(['User-Agent' => BROWSER])->get(route('home'))->assertOk();

    $visit = CrawlerVisit::sole();
    expect($visit->crawler)->toBe('Google')->and($visit->path)->toBe('/')->and($visit->hits)->toBe(2);
});

test('admins see activity for the chosen period', function () {
    $this->travelTo('2026-12-29 12:00:00');
    Product::factory()->create(['slug' => 'polo', 'name' => 'Maica Polo', 'is_active' => true]);
    recordVisit(['path' => '/', 'entry' => true, 'referrer' => 'https://www.instagram.com/']);
    recordVisit(['path' => '/products/polo', 'entry' => false]);
    recordVisit(['path' => '/products/polo', 'entry' => true], '203.0.113.6');
    recordVisit(['path' => '/cart', 'entry' => false], '203.0.113.6');
    Order::factory()->create(['created_at' => now()]);
    Order::factory()->create(['created_at' => now()->subDays(20)]);
    StorefrontVisit::factory()->create(['visited_on' => '2026-12-10', 'path' => '/', 'views' => 5]);
    CrawlerVisit::factory()->create(['visited_on' => '2026-12-29', 'crawler' => 'Google', 'hits' => 3]);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('api.admin.seo.activity', ['days' => 7]))
        ->assertOk()
        ->assertJsonPath('data.totals', ['online' => 2, 'visitors' => 2, 'views' => 4, 'orders' => 1])
        ->assertJsonCount(7, 'data.daily')
        ->assertJsonPath('data.daily.6', ['date' => '2026-12-29', 'visitors' => 2, 'views' => 4])
        ->assertJsonPath('data.daily.0', ['date' => '2026-12-23', 'visitors' => 0, 'views' => 0])
        ->assertJsonPath('data.pages.0', ['path' => '/products/polo', 'name' => 'Maica Polo', 'visitors' => 2, 'views' => 2])
        ->assertJsonPath('data.steps', ['product' => 2, 'cart' => 1, 'checkout' => 0])
        ->assertJsonPath('data.crawlers.0.name', 'Google')
        ->assertJsonPath('data.crawlers.0.hits', 3)
        ->assertJsonPath('data.counting_since', '2026-12-10');

    expect(collect($response->json('data.sources'))->pluck('visitors', 'name')->all())->toEqual(['Instagram' => 1, 'Direct' => 1])
        ->and($response->getContent())->not->toContain('visitor_hash');
    $this->getJson(route('api.admin.seo.activity', ['days' => 30]))->assertJsonPath('data.totals.views', 9);
    $this->getJson(route('api.admin.seo.activity', ['days' => 5000]))->assertUnprocessable();
});

test('activity needs permission to view seo', function () {
    $this->getJson(route('api.admin.seo.activity'))->assertUnauthorized();
    $employee = User::factory()->employee()->create();
    $this->actingAs($employee)->getJson(route('api.admin.seo.activity'))->assertForbidden();
    $employee->givePermissionTo(Permission::findOrCreate('seo.read', 'web'));
    $this->actingAs($employee->fresh())->getJson(route('api.admin.seo.activity'))->assertOk();
});

test('activity older than the limit is removed', function () {
    config(['seo.activity.keep_days' => 90]);
    StorefrontVisit::factory()->create(['visited_on' => now()->subDays(91)->toDateString()]);
    StorefrontVisit::factory()->create(['visited_on' => now()->subDays(80)->toDateString()]);
    CrawlerVisit::factory()->create(['visited_on' => now()->subDays(91)->toDateString()]);

    app(StorefrontActivity::class)->prune();

    expect(StorefrontVisit::count())->toBe(1)->and(CrawlerVisit::count())->toBe(0);
});
