<?php

use App\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function counterSale(ProductVariant $variant, array $attributes = []): InventoryMovement
{
    return InventoryMovement::factory()->sold()->for($variant, 'variant')->create([
        'quantity' => 2,
        'unit_amount_cents' => 1800,
        ...$attributes,
    ]);
}

test('admins can refund part of a sale at the price paid and restock it', function () {
    $admin = User::factory()->admin()->create();
    $variant = ProductVariant::factory()->create(['stock_quantity' => 0, 'price_cents' => 9900]);
    $sale = counterSale($variant);

    $this->actingAs($admin)
        ->postJson(route('api.admin.inventory.refunds.store', $sale), ['quantity' => 1, 'note' => 'Wrong size'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'refunded')
        ->assertJsonPath('data.quantity', 1)
        ->assertJsonPath('data.unit_amount_cents', 1800)
        ->assertJsonPath('data.balance_after', 1)
        ->assertJsonPath('data.note', 'Wrong size')
        ->assertJsonPath('data.user.id', $admin->id);

    $this->assertDatabaseHas('inventory_movements', [
        'type' => 'refunded',
        'refunded_movement_id' => $sale->id,
        'product_variant_id' => $variant->id,
        'user_id' => $admin->id,
    ]);
    expect($variant->fresh()->stock_quantity)->toBe(1)
        ->and($sale->fresh()->refunded_quantity)->toBe(1)
        ->and($sale->fresh()->quantity)->toBe(2);
});

test('a sale cannot be refunded beyond the quantity sold', function () {
    $admin = User::factory()->admin()->create();
    $variant = ProductVariant::factory()->create(['stock_quantity' => 0]);
    $sale = counterSale($variant);
    $url = route('api.admin.inventory.refunds.store', $sale);

    $this->actingAs($admin)->postJson($url, ['quantity' => 3])->assertJsonValidationErrors('quantity');
    $this->actingAs($admin)->postJson($url, ['quantity' => 2])->assertCreated();
    $this->actingAs($admin)->postJson($url, ['quantity' => 1])->assertJsonValidationErrors('quantity');

    expect($variant->fresh()->stock_quantity)->toBe(2)
        ->and($sale->fresh()->refunded_quantity)->toBe(2)
        ->and(InventoryMovement::query()->count())->toBe(2);
});

test('refund input is strictly validated', function (array $payload, string $field) {
    $sale = counterSale(ProductVariant::factory()->create());

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('api.admin.inventory.refunds.store', $sale), $payload)
        ->assertJsonValidationErrors($field);
})->with([
    'missing quantity' => [[], 'quantity'],
    'zero quantity' => [['quantity' => 0], 'quantity'],
    'negative quantity' => [['quantity' => -1], 'quantity'],
    'long note' => [['quantity' => 1, 'note' => str_repeat('a', 501)], 'note'],
]);

test('only sales can be refunded', function () {
    $receipt = InventoryMovement::factory()->create(['quantity' => 5]);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('api.admin.inventory.refunds.store', $receipt), ['quantity' => 1])
        ->assertJsonValidationErrors('quantity');

    expect(InventoryMovement::query()->count())->toBe(1);
});

test('a sale whose variant was deleted cannot be refunded', function () {
    $sale = InventoryMovement::factory()->sold()->create(['product_variant_id' => null, 'quantity' => 1]);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('api.admin.inventory.refunds.store', $sale), ['quantity' => 1])
        ->assertJsonValidationErrors('quantity');

    expect($sale->fresh()->refunded_quantity)->toBe(0);
});

test('items of an inactive variant can still be refunded', function () {
    $variant = ProductVariant::factory()->create(['stock_quantity' => 0, 'is_active' => false]);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('api.admin.inventory.refunds.store', counterSale($variant)), ['quantity' => 1])
        ->assertCreated();

    expect($variant->fresh()->stock_quantity)->toBe(1);
});

test('employees with every inventory permission cannot refund', function () {
    $permissions = collect(['create', 'read', 'update', 'delete'])
        ->map(fn (string $action) => Permission::findOrCreate("inventory.{$action}"));
    $employee = User::factory()->create();
    $employee->assignRole(Role::findOrCreate('employee')->syncPermissions($permissions));
    $variant = ProductVariant::factory()->create(['stock_quantity' => 0]);
    $sale = counterSale($variant);

    $this->actingAs($employee)
        ->getJson(route('api.admin.inventory.index'))
        ->assertSuccessful();
    $this->actingAs($employee)
        ->postJson(route('api.admin.inventory.refunds.store', $sale), ['quantity' => 1])
        ->assertForbidden();
    $this->actingAs($employee)
        ->getJson(route('api.admin.inventory.refundable-sales', $variant))
        ->assertForbidden();

    expect($variant->fresh()->stock_quantity)->toBe(0);
});

test('the regular stock endpoint does not accept refunds', function () {
    $variant = ProductVariant::factory()->create(['stock_quantity' => 0]);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('api.admin.inventory.store'), [
            'product_variant_id' => $variant->id,
            'type' => 'refunded',
            'quantity' => 1,
        ])
        ->assertJsonValidationErrors('type');

    expect($variant->fresh()->stock_quantity)->toBe(0);
});

test('refundable sales list only open sales of that variant, newest first', function () {
    $variant = ProductVariant::factory()->create();
    $older = counterSale($variant, ['created_at' => now()->subDays(2), 'refunded_quantity' => 1]);
    $newer = counterSale($variant, ['created_at' => now()->subDay()]);
    counterSale($variant, ['refunded_quantity' => 2]);
    counterSale(ProductVariant::factory()->create());
    InventoryMovement::factory()->for($variant, 'variant')->create();

    $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('api.admin.inventory.refundable-sales', $variant))
        ->assertSuccessful()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('data.1.refunded_quantity', 1);
});

test('the inventory listing says which variants have sales left to refund', function () {
    $refundable = ProductVariant::factory()->create();
    $settled = ProductVariant::factory()->create();
    counterSale($refundable);
    counterSale($settled, ['refunded_quantity' => 2]);

    $variants = $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('api.admin.inventory.index'))
        ->assertSuccessful()
        ->json('data.variants.data');

    expect(array_column($variants, 'has_refundable_sales', 'id'))
        ->toBe([$refundable->id => true, $settled->id => false]);
});

test('refunds reduce totals on the day of the original sale', function () {
    $this->travelTo(Carbon::parse('2026-09-12 12:00:00'));
    $admin = User::factory()->admin()->create();
    $variant = ProductVariant::factory()->create(['stock_quantity' => 0]);
    $yesterday = counterSale($variant, ['quantity' => 3, 'unit_amount_cents' => 2000, 'product_name' => 'Tee', 'created_at' => now()->subDay()]);
    $partial = counterSale($variant, ['quantity' => 2, 'unit_amount_cents' => 4500, 'product_name' => 'Tee']);
    $full = counterSale($variant, ['quantity' => 1, 'unit_amount_cents' => 7000, 'product_name' => 'Tee']);

    foreach ([[$yesterday, 1], [$partial, 1], [$full, 1]] as [$sale, $quantity]) {
        $this->actingAs($admin)
            ->postJson(route('api.admin.inventory.refunds.store', $sale), ['quantity' => $quantity])
            ->assertCreated();
    }

    $this->actingAs($admin)->getJson(route('api.admin.inventory.index'))
        ->assertJsonPath('data.metrics.sales_today', 1)
        ->assertJsonPath('data.metrics.revenue_today_cents', 4500);

    $this->actingAs($admin)->getJson(route('api.admin.dashboard'))
        ->assertJsonPath('data.metrics.counter_sales_count', 2)
        ->assertJsonPath('data.metrics.units_sold_count', 3)
        ->assertJsonPath('data.metrics.revenue_cents', 8500)
        ->assertJsonPath('data.dailySales.today.revenue_cents', 4500)
        ->assertJsonPath('data.dailySales.today.units_sold_count', 1)
        ->assertJsonPath('data.dailySales.days.5.revenue_cents', 4000)
        ->assertJsonPath('data.dailySales.days.5.units_sold_count', 2)
        ->assertJsonPath('data.salesSeries.week.6.revenue_cents', 4500)
        ->assertJsonPath('data.salesSeries.week.5.revenue_cents', 4000)
        ->assertJsonPath('data.topProducts.0.quantity', 3)
        ->assertJsonPath('data.topProducts.0.revenue_cents', 8500);

    expect(InventoryMovement::query()->where('type', InventoryMovementType::Refunded)->count())->toBe(3);
});
