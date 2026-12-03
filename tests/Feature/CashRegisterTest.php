<?php

use App\Models\Business;
use App\Models\CashRegister;
use App\Models\FinancialMovement;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('an administrator can open and reconcile a cash register using cash movements only', function () {
    $business = Business::factory()->create();
    $admin = User::factory()->create(['business_id' => $business->id, 'role' => 'admin']);

    $this->actingAs($admin)->post(route('cash-registers.open'), [
        'opening_amount' => 10000,
    ])->assertRedirect(route('cash-registers.index'));

    $cashRegister = CashRegister::where('business_id', $business->id)->firstOrFail();

    FinancialMovement::create([
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'type' => 'product_sale',
        'direction' => 'income',
        'amount' => 8000,
        'description' => 'Venta en efectivo',
        'metadata' => ['payment_method' => 'efectivo'],
        'transacted_at' => now(),
    ]);
    FinancialMovement::create([
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'type' => 'expense',
        'direction' => 'expense',
        'amount' => 3000,
        'description' => 'Compra de insumos',
        'metadata' => ['payment_method' => 'efectivo'],
        'transacted_at' => now(),
    ]);
    FinancialMovement::create([
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'type' => 'product_sale',
        'direction' => 'income',
        'amount' => 99000,
        'description' => 'Venta por tarjeta',
        'metadata' => ['payment_method' => 'tarjeta'],
        'transacted_at' => now(),
    ]);

    $this->actingAs($admin)->get(route('cash-registers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('current.id', $cashRegister->id)
            ->where('current.expected_amount', 15000)
        );

    $this->actingAs($admin)->post(route('cash-registers.close', $cashRegister), [
        'counted_amount' => 14000,
    ])->assertRedirect(route('cash-registers.index'));

    $this->assertDatabaseHas('cash_registers', [
        'id' => $cashRegister->id,
        'status' => 'closed',
        'expected_amount' => 15000,
        'counted_amount' => 14000,
        'difference_amount' => -1000,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'action' => 'cash_register.closed',
    ]);
});

test('employees cannot open or close the cash register', function () {
    $business = Business::factory()->create();
    $admin = User::factory()->create(['business_id' => $business->id, 'role' => 'admin']);
    $employee = User::factory()->create(['business_id' => $business->id, 'role' => 'empleado']);
    $cashRegister = CashRegister::create([
        'business_id' => $business->id,
        'opened_by' => $admin->id,
        'opening_amount' => 10000,
        'status' => 'open',
        'opened_at' => now(),
    ]);

    $this->actingAs($employee)->post(route('cash-registers.open'), ['opening_amount' => 10000])->assertForbidden();
    $this->actingAs($employee)->post(route('cash-registers.close', $cashRegister), ['counted_amount' => 10000])->assertForbidden();
});
