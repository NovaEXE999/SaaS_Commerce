<?php

use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

test('administrators can record an expense in their business ledger', function () {
    $business = Business::factory()->create(['settings' => ['timezone' => 'America/Bogota']]);
    $admin = User::factory()->create(['business_id' => $business->id, 'role' => 'admin']);

    $this->actingAs($admin)->post(route('financial-movements.store'), [
        'category' => 'Arriendo',
        'description' => 'Arriendo del local',
        'amount' => 900000,
        'payment_method' => 'transferencia',
        'transacted_on' => CarbonImmutable::now('America/Bogota')->format('Y-m-d'),
    ])->assertRedirect(route('financial-movements.index'));

    $this->assertDatabaseHas('financial_movements', [
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'type' => 'expense',
        'direction' => 'expense',
        'amount' => 900000,
        'description' => 'Arriendo del local',
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'action' => 'financial.expense_recorded',
    ]);

    $this->actingAs($admin)->get(route('reports.index', ['period' => 'diario']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('resumen.egresos', 900000)
            ->where('resumen.neto', -900000)
        );
});

test('employees cannot access or record financial movements', function () {
    $business = Business::factory()->create();
    $employee = User::factory()->create(['business_id' => $business->id, 'role' => 'empleado']);

    $this->actingAs($employee)->get(route('financial-movements.index'))->assertForbidden();
    $this->actingAs($employee)->post(route('financial-movements.store'), [
        'category' => 'Insumos',
        'description' => 'Compra de prueba',
        'amount' => 1000,
        'transacted_on' => CarbonImmutable::now('America/Bogota')->format('Y-m-d'),
    ])->assertForbidden();
});
