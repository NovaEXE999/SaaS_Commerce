<?php

use App\Models\Business;
use App\Models\FinancialMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('an administrator can refund a sale once and restore its product stock', function () {
    $business = Business::factory()->create();
    $admin = User::factory()->create(['business_id' => $business->id, 'role' => 'admin']);
    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Cuaderno',
        'price' => 10000,
        'stock' => 3,
    ]);
    $sale = Sale::create([
        'business_id' => $business->id,
        'user_id' => $admin->id,
        'total_amount' => 20000,
        'payment_method' => 'efectivo',
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 2,
        'unit_price' => 10000,
        'subtotal' => 20000,
    ]);

    $this->actingAs($admin)->post(route('sales.refund', $sale), [
        'reason' => 'El cliente devolvió los productos sin usar.',
    ])->assertRedirect();

    expect($product->fresh()->stock)->toBe(5);
    $this->assertDatabaseHas('financial_movements', [
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'type' => 'refund',
        'direction' => 'expense',
        'amount' => 20000,
        'reference_type' => $sale->getMorphClass(),
        'reference_id' => $sale->id,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'action' => 'sale.refunded',
    ]);
    $this->actingAs($admin)->get(route('reports.index', ['period' => 'diario']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('resumen.egresos', 20000)
            ->where('resumen.neto', 0)
        );

    $this->actingAs($admin)->post(route('sales.refund', $sale), [
        'reason' => 'Segundo intento que debe ser rechazado.',
    ])->assertSessionHasErrors('sale');

    expect(FinancialMovement::where('type', 'refund')->count())->toBe(1)
        ->and($product->fresh()->stock)->toBe(5);
});

test('an employee cannot refund a sale from another permitted sales screen', function () {
    $business = Business::factory()->create();
    $admin = User::factory()->create(['business_id' => $business->id, 'role' => 'admin']);
    $employee = User::factory()->create(['business_id' => $business->id, 'role' => 'empleado']);
    $sale = Sale::create([
        'business_id' => $business->id,
        'user_id' => $admin->id,
        'total_amount' => 10000,
        'payment_method' => 'efectivo',
    ]);

    $this->actingAs($employee)->post(route('sales.refund', $sale), [
        'reason' => 'El empleado no tiene permisos para esta operación.',
    ])->assertForbidden();
});
