<?php

use App\Models\Business;
use App\Models\Customer;
use App\Models\FinancialMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('sales create page renders with available products and customers', function () {
    $business = Business::factory()->create();
    $user = User::factory()->create(['business_id' => $business->id]);

    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Bolígrafo Azul',
        'price' => 1200.00,
        'stock' => 15,
    ]);

    $response = $this->actingAs($user)->get(route('sales.create'));

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Sales/Create')
        ->has('products', 1)
        ->where('products.0.id', $product->id)
        ->where('products.0.name', 'Bolígrafo Azul')
    );
});

test('sales index lists sales belonging to the current business', function () {
    $business = Business::factory()->create();
    $user = User::factory()->create(['business_id' => $business->id]);

    $sale = Sale::create([
        'business_id' => $business->id,
        'user_id' => $user->id,
        'total_amount' => 15000.00,
        'payment_method' => 'efectivo',
    ]);

    $otherBusiness = Business::factory()->create();
    $otherSale = Sale::create([
        'business_id' => $otherBusiness->id,
        'user_id' => User::factory()->create(['business_id' => $otherBusiness->id])->id,
        'total_amount' => 99000.00,
        'payment_method' => 'tarjeta',
    ]);

    $response = $this->actingAs($user)->get(route('sales.index'));

    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Sales/Index')
        ->has('sales.data', 1)
        ->where('sales.data.0.id', $sale->id)
    );
});

test('user can register a cash sale and customer accumulates points', function () {
    $business = Business::factory()->create();
    $user = User::factory()->create(['business_id' => $business->id]);

    $customer = Customer::create([
        'business_id' => $business->id,
        'name' => 'Juan Pérez',
        'phone' => '3001234567',
        'points' => 0,
    ]);

    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Resma Papel Carta',
        'price' => 20000.00,
        'stock' => 10,
    ]);

    $response = $this->actingAs($user)->post(route('sales.store'), [
        'customer_id' => $customer->id,
        'payment_method' => 'efectivo',
        'cash_received' => 50000,
        'products' => [
            ['id' => $product->id, 'quantity' => 2], // Total = 40.000 COP -> 8 puntos
        ],
    ]);

    $response->assertRedirect(route('dashboard'));

    // Verificar que el stock se redujo
    expect($product->fresh()->stock)->toBe(8);

    // Verificar que la venta fue registrada
    $this->assertDatabaseHas('sales', [
        'business_id' => $business->id,
        'user_id' => $user->id,
        'total_amount' => 40000.00,
        'payment_method' => 'efectivo',
    ]);

    // Verificar que los ítems individuales de la venta fueron registrados
    $this->assertDatabaseHas('sale_items', [
        'product_id' => $product->id,
        'quantity' => 2,
        'unit_price' => 20000.00,
        'subtotal' => 40000.00,
    ]);

    $this->assertDatabaseHas('financial_movements', [
        'business_id' => $business->id,
        'actor_id' => $user->id,
        'type' => 'product_sale',
        'direction' => 'income',
        'amount' => 40000.00,
    ]);
    $movement = FinancialMovement::where('type', 'product_sale')->firstOrFail();
    expect($movement->metadata)->toMatchArray([
        'payment_method' => 'efectivo',
        'cash_received' => 50000,
        'change_due' => 10000,
    ]);

    // Verificar que el cliente acumuló 8 puntos (40.000 / 5.000)
    expect($customer->fresh()->points)->toBe(8);
});

test('user can register a direct service charge without creating a customer or appointment', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $cashier = User::factory()->create(['business_id' => $business->id]);
    $provider = User::factory()->create(['business_id' => $business->id]);
    $service = Service::create([
        'business_id' => $business->id,
        'name' => 'Corte clásico',
        'price' => 25000,
        'duration_minutes' => 30,
    ]);

    $this->actingAs($cashier)
        ->post(route('sales.store'), [
            'payment_method' => 'efectivo',
            'cash_received' => 30000,
            'services' => [
                ['id' => $service->id, 'provider_id' => $provider->id, 'quantity' => 1],
            ],
        ])
        ->assertRedirect(route('dashboard'));

    $sale = Sale::sole();

    expect($sale->customer_id)->toBeNull()
        ->and($sale->appointment_id)->toBeNull()
        ->and((float) $sale->total_amount)->toBe(25000.0);

    $this->assertDatabaseHas('sale_service_items', [
        'sale_id' => $sale->id,
        'service_id' => $service->id,
        'provider_id' => $provider->id,
        'quantity' => 1,
        'unit_price' => 25000,
        'subtotal' => 25000,
    ]);
    $this->assertDatabaseHas('financial_movements', [
        'business_id' => $business->id,
        'type' => 'quick_sale',
        'direction' => 'income',
        'amount' => 25000,
    ]);
});
