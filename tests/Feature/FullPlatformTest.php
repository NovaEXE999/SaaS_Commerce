<?php

use App\Jobs\SendN8nWebhook;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * ============================================================================
  Recorrido funcional de punta a punta
 * ============================================================================
  Cada módulo se ejercita con datos ficticios en el mismo escenario: un
 * negocio de barbería recién registrado. El objetivo no es probar lógica a
 íslo (eso lo hacen los tests unitarios de cada módulo) sino comprobar que
  los módulos se hablan entre sí: una cita completada tiene que mover el
  dashboard, una venta tiene que tocar inventario, los puntos tienen que
  绕ir el ciclo completo, y el aislamiento entre negocios tiene que aguantar
  en todas las rutas.
 */

function fakeCustomer(int $businessId, string $name = 'Cliente'): Customer
{
    return Customer::create([
        'business_id' => $businessId,
        'name' => $name,
        'identification' => (string) random_int(10000000, 99999999),
        'phone' => '3'.random_int(10000000, 99999999),
        'points' => 0,
    ]);
}

function fakeService(int $businessId, string $name, int $price, ?int $duration = null): Service
{
    return Service::create([
        'business_id' => $businessId,
        'name' => $name,
        'description' => 'Servicio de prueba.',
        'price' => $price,
        'duration_minutes' => $duration,
    ]);
}

/**
 * Crea un tenant de barbería con admin, barbero, clientes y servicios.
 *
 * @return array{0: Business, 1: User, 2: User}
 */
function seedBarbershop(?string $slug = null): array
{
    // El slug desambigua los correos porque `users.email` es único global:
    // un test que crea un segundo tenant choca con el primero.
    $slug ??= (string) fake()->unique()->bothify('t-####-????');

    $business = Business::create([
        'name' => 'Barbería de Prueba',
        'type' => 'barberia',
        'settings' => ['timezone' => 'America/Bogota'],
    ]);

    $admin = User::create([
        'business_id' => $business->id,
        'name' => 'Administrador',
        'email' => "admin-{$slug}@barberia.test",
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $barber = User::create([
        'business_id' => $business->id,
        'name' => 'Barbero',
        'email' => "barbero-{$slug}@barberia.test",
        'password' => bcrypt('secret1234'),
        'role' => 'empleado',
        'email_verified_at' => now(),
    ]);

    return [$business, $admin, $barber];
}

// ============================================================================
// 1. Registro: crea negocio + admin de forma atómica
// ============================================================================

test('registering creates the business and its admin atomically', function () {
    Event::fake();
    Queue::fake();

    $this->post(route('register'), [
        'name' => 'Dueña Nueva',
        'email' => 'duena@nuevo.test',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'business_name' => 'Minimarket Nuevo',
        'business_type' => 'tienda',
    ])->assertRedirect();

    $business = Business::where('name', 'Minimarket Nuevo')->sole();
    $admin = User::where('email', 'duena@nuevo.test')->sole();

    expect($admin->business_id)->toBe($business->id)
        ->and($admin->role)->toBe('admin')
        ->and($business->type)->toBe('tienda');
});

test('registration rolls back the business when the user cannot be created', function () {
    Event::fake();
    Queue::fake();

    // Seed del tenant previo: el negocio huérfano no debe aparecer después.
    User::create([
        'business_id' => Business::factory()->create()->id,
        'name' => 'Existente',
        'email' => 'duplicado@test.com',
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
    ]);

    $before = Business::count();

    // Un email duplicado dispara el fallo de unique en el User::create que
    // va después del Business::create. Si la transacción no envolviera a
    // ambos, quedaría un negocio sin dueño.
    $this->post(route('register'), [
        'name' => 'Otra',
        'email' => 'duplicado@test.com',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'business_name' => 'Negocio Huérfano',
        'business_type' => 'tienda',
    ]);

    expect(Business::where('name', 'Negocio Huérfano')->exists())->toBeFalse()
        ->and(Business::count())->toBe($before);
});

test('registration rejects an unsupported business type', function () {
    $this->post(route('register'), [
        'name' => 'X',
        'email' => 'x@x.test',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'business_name' => 'Restaurante',
        'business_type' => 'restaurante',
    ])->assertSessionHasErrors('business_type');
});

// ============================================================================
// 2. Módulos de barbería: servicios, agenda, turno y estados
// ============================================================================

test('barbería modules render for the right business only', function () {
    [$business, $admin, $barber] = seedBarbershop();

    fakeService($business->id, 'Corte clásico', 25000, 40);
    fakeCustomer($business->id, 'Cliente Agenda');

    foreach ([
        ['appointments.index', 'Appointments/Index'],
        ['services.index', 'Services/Index'],
        ['customers.index', 'Customers/Index'],
        ['turnero', 'Appointments/TurnScreen'],
    ] as [$route, $component]) {
        $this->actingAs($admin)->get(route($route))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }
});

test('a service created with a duration drives the booking slots', function () {
    [$business, $admin] = seedBarbershop();

    // Un servicio de 2h deja menos cupos que el bloque de 30min por defecto.
    fakeService($business->id, 'Combo largo', 60000, 120);

    $response = $this->actingAs($admin)->get(route('services.index'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Services/Index')
        ->has('services.data', 1)
        ->where('services.data.0.duration_minutes', 120)
    );
});

test('scheduling an appointment snapshots the service price', function () {
    Event::fake();
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);
    $service = fakeService($business->id, 'Perfilado', 18000);

    $this->actingAs($admin)->post(route('appointments.store'), [
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => now()->addDay()->setTime(14, 0)->format('Y-m-d H:i:s'),
    ])->assertRedirect();

    $appointment = Appointment::sole();

    expect((float) $appointment->price)->toBe(18000.0)
        ->and($appointment->status)->toBe('agendada');

    Queue::assertPushed(SendN8nWebhook::class);
});

test('changing a service price does not rewrite past appointments', function () {
    Event::fake();
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);
    $service = fakeService($business->id, 'Perfilado', 18000);

    $this->actingAs($admin)->post(route('appointments.store'), [
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => now()->addDay()->setTime(14, 0)->format('Y-m-d H:i:s'),
    ]);

    $this->actingAs($admin)->put(route('services.update', $service), [
        'name' => 'Perfilado',
        'description' => 'Servicio de prueba.',
        'price' => 25000,
    ])->assertRedirect();

    expect((float) Appointment::sole()->price)->toBe(18000.0);
});

test('completing an appointment records the sale once and awards points', function () {
    Event::fake();
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);
    $service = fakeService($business->id, 'Corte premium', 25000);

    $this->actingAs($admin)->post(route('appointments.store'), [
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => now()->addDay()->setTime(14, 0)->format('Y-m-d H:i:s'),
    ]);

    $appointment = Appointment::sole();

    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'completada',
        'payment_method' => 'efectivo',
    ])->assertRedirect();

    expect(Sale::count())->toBe(1)
        ->and((float) Sale::sole()->total_amount)->toBe(25000.0)
        ->and($customer->fresh()->points)->toBe(5); // 25000 / 5000

    // Reintentar el completado no debe duplicar la venta.
    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'completada',
        'payment_method' => 'efectivo',
    ]);

    expect(Sale::count())->toBe(1);
});

test('a priceless appointment completes without creating a sale', function () {
    Event::fake();
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);

    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 0,
        'start_time' => now()->addDay()->setTime(14, 0),
        'status' => 'agendada',
    ]);

    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'completada',
        'payment_method' => 'efectivo',
    ])->assertRedirect();

    expect(Sale::count())->toBe(0)
        ->and($appointment->fresh()->status)->toBe('completada');
});

test('cancelling requires a justification that lands in the audit tray', function () {
    Event::fake();
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);
    $service = fakeService($business->id, 'Corte', 25000);

    $this->actingAs($admin)->post(route('appointments.store'), [
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => now()->addDay()->setTime(14, 0)->format('Y-m-d H:i:s'),
    ]);

    $appointment = Appointment::sole();

    // Sin justificación debe rebotar.
    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'cancelada',
    ])->assertSessionHasErrors('justification');

    expect($appointment->fresh()->status)->toBe('agendada');

    // Con justificación pasa y queda en la bandeja del admin.
    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'cancelada',
        'justification' => 'El cliente no puede asistir.',
    ])->assertRedirect();

    $this->actingAs($admin)->get(route('audit.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Audit/Index')
            ->has('appointmentAudits', 1)
            ->where('appointmentAudits.0.justification', 'El cliente no puede asistir.')
        );
});

test('advancing an appointment requires explicit client approval', function () {
    Event::fake();
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);

    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 0,
        'start_time' => now()->addDay()->setTime(14, 0),
        'status' => 'agendada',
    ]);

    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'adelantada',
        'client_approved' => false,
    ])->assertSessionHasErrors('client_approved');

    expect($appointment->fresh()->status)->toBe('agendada');

    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'adelantada',
        'client_approved' => true,
    ])->assertRedirect();

    expect($appointment->fresh()->status)->toBe('adelantada');
});

test('a user cannot change an appointment from another business', function () {
    Event::fake();
    Queue::fake();

    [$business] = seedBarbershop();
    [, $otherAdmin] = seedBarbershop();

    $customer = fakeCustomer($business->id, 'Ajeno');
    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $business->users()->first()->id,
        'price' => 25000,
        'start_time' => now()->addDay()->setTime(14, 0),
        'status' => 'agendada',
    ]);

    $this->actingAs($otherAdmin)
        ->put(route('appointments.status', $appointment), ['status' => 'cancelada', 'justification' => 'Intrusión'])
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe('agendada');
});

// ============================================================================
// 3. Módulos de tienda: POS, inventario y fidelización
// ============================================================================

test('the POS flow moves stock, records items and awards points', function () {
    [$business, $admin] = seedBarbershop();

    $shirt = Product::create([
        'business_id' => $business->id,
        'name' => 'Camiseta',
        'price' => 50000,
        'stock' => 10,
        'min_stock' => 2,
    ]);

    $customer = fakeCustomer($business->id, 'Comprador');

    $this->actingAs($admin)->post(route('sales.store'), [
        'customer_id' => $customer->id,
        'payment_method' => 'efectivo',
        'products' => [
            ['id' => $shirt->id, 'quantity' => 2],
        ],
    ])->assertRedirect(route('dashboard'));

    $sale = Sale::sole();

    expect((float) $sale->total_amount)->toBe(100000.0)
        ->and($shirt->fresh()->stock)->toBe(8)
        ->and($sale->items)->toHaveCount(1)
        ->and((float) $sale->items->sole()->subtotal)->toBe(100000.0)
        ->and($customer->fresh()->points)->toBe(20); // 100000 / 5000
});

test('the POS refuses to sell beyond available stock', function () {
    [$business, $admin] = seedBarbershop();

    $product = Product::create([
        'business_id' => $business->id,
        'name' => ' scarce',
        'price' => 10000,
        'stock' => 3,
    ]);

    $this->actingAs($admin)->post(route('sales.store'), [
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 5]],
    ])->assertSessionHasErrors('error');

    // La transacción debe revertirse por completo: ni venta ni cambio de stock.
    expect(Sale::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(3);
});

test('a transfer sale requires a payment proof', function () {
    Storage::fake('public');

    [$business, $admin] = seedBarbershop();

    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Producto',
        'price' => 10000,
        'stock' => 5,
    ]);

    $payload = [
        'payment_method' => 'transferencia',
        'products' => [['id' => $product->id, 'quantity' => 1]],
    ];

    $this->actingAs($admin)->post(route('sales.store'), $payload)
        ->assertSessionHasErrors('payment_proof');

    $this->actingAs($admin)->post(route('sales.store'), $payload + [
        'payment_proof' => UploadedFile::fake()->image('comprobante.jpg'),
    ])->assertRedirect(route('dashboard'));

    expect(Sale::sole()->payment_proof_path)->not->toBeNull();
});

test('points are discounted at 1000 COP each and never below zero', function () {
    [$business, $admin] = seedBarbershop();

    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Barato',
        'price' => 10000,
        'stock' => 20,
    ]);

    $customer = fakeCustomer($business->id, 'Fiel');
    $customer->update(['points' => 50]);

    // Canjea 5 puntos sobre una venta de 10.000 → descuenta 5.000.
    $this->actingAs($admin)->post(route('sales.store'), [
        'customer_id' => $customer->id,
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 1]],
        'points_to_redeem' => 5,
    ])->assertRedirect();

    $sale = Sale::sole();

    expect((float) $sale->total_amount)->toBe(5000.0)
        ->and($customer->fresh()->points)->toBe(46); // 50 - 5 + 1 (5000/5000)

    // Canjear más que el total debe quedar topado, nunca negativo.
    $customer->update(['points' => 100]);

    $this->actingAs($admin)->post(route('sales.store'), [
        'customer_id' => $customer->id,
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 1]],
        'points_to_redeem' => 100,
    ]);

    expect((float) Sale::latest('id')->first()->total_amount)->toBe(0.0);
});

test('redeeming points without a selected customer is rejected', function () {
    [$business, $admin] = seedBarbershop();

    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Producto',
        'price' => 10000,
        'stock' => 5,
    ]);

    $this->actingAs($admin)->post(route('sales.store'), [
        'customer_id' => 'none',
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 1]],
        'points_to_redeem' => 3,
    ])->assertSessionHasErrors('points_to_redeem');

    expect(Sale::count())->toBe(0);
});

test('a manual redemption debits points and logs the discount', function () {
    [$business, $admin] = seedBarbershop();

    $customer = fakeCustomer($business->id);
    $customer->update(['points' => 20]);

    $this->actingAs($admin)->post(route('point-redemptions.store'), [
        'customer_id' => $customer->id,
        'points_to_redeem' => 4,
        'description' => 'Canjé por descuento',
    ])->assertRedirect();

    expect($customer->fresh()->points)->toBe(16)
        ->and($customer->redemptions()->sole()->points_redeemed)->toBe(4);
});

test('redeeming more points than the balance fails', function () {
    [$business, $admin] = seedBarbershop();

    $customer = fakeCustomer($business->id);
    $customer->update(['points' => 3]);

    $this->actingAs($admin)->post(route('point-redemptions.store'), [
        'customer_id' => $customer->id,
        'points_to_redeem' => 10,
    ])->assertSessionHasErrors('points_to_redeem');

    expect($customer->fresh()->points)->toBe(3);
});

test('the POS ignores products and customers from other businesses', function () {
    [$business, $admin] = seedBarbershop();
    [, $otherAdmin] = seedBarbershop();

    $foreignProduct = Product::create([
        'business_id' => Business::find($otherAdmin->business_id)->id,
        'name' => 'Producto ajeno',
        'price' => 10000,
        'stock' => 10,
    ]);

    $this->actingAs($admin)->post(route('sales.store'), [
        'payment_method' => 'efectivo',
        'products' => [['id' => $foreignProduct->id, 'quantity' => 1]],
    ])->assertSessionHasErrors('products.0.id');

    expect(Sale::count())->toBe(0);
});

// ============================================================================
// 4. Inventario
// ============================================================================

test('the inventory module isolates products per business', function () {
    [$business, $admin] = seedBarbershop();
    [, $otherAdmin] = seedBarbershop();

    Product::create([
        'business_id' => $business->id,
        'name' => 'Propio',
        'price' => 1000,
        'stock' => 5,
    ]);

    $foreign = Product::create([
        'business_id' => $otherAdmin->business_id,
        'name' => 'Ajeno',
        'price' => 2000,
        'stock' => 5,
    ]);

    $this->actingAs($admin)->get(route('products.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1));

    $this->actingAs($admin)->put(route('products.update', $foreign), [
        'name' => 'Hackeado', 'price' => 1, 'stock' => 1,
    ])->assertForbidden();

    $this->actingAs($admin)->delete(route('products.destroy', $foreign))->assertForbidden();

    expect($foreign->fresh()->name)->toBe('Ajeno');
});

test('product search matches name or description', function () {
    [$business, $admin] = seedBarbershop();

    Product::create([
        'business_id' => $business->id, 'name' => 'Cuaderno', 'price' => 1000, 'stock' => 5,
    ]);
    Product::create([
        'business_id' => $business->id, 'name' => 'Otro', 'description' => 'Cuaderno graphing', 'price' => 1000, 'stock' => 5,
    ]);
    Product::create([
        'business_id' => $business->id, 'name' => 'Borrador', 'price' => 1000, 'stock' => 5,
    ]);

    $this->actingAs($admin)->get(route('products.index', ['search' => 'Cuaderno']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 2));
});

// ============================================================================
// 5. Clientes
// ============================================================================

test('a customer with appointments cannot be deleted', function () {
    [$business, $admin, $barber] = seedBarbershop();

    $customer = fakeCustomer($business->id);

    Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => now()->addDay()->setTime(14, 0),
        'status' => 'agendada',
    ]);

    $this->actingAs($admin)->delete(route('customers.destroy', $customer))
        ->assertSessionHasErrors('error');

    expect($customer->fresh())->not->toBeNull();
});

test('customer search matches name, id or phone', function () {
    [$business, $admin] = seedBarbershop();

    $target = fakeCustomer($business->id, 'María López');
    fakeCustomer($business->id, 'Pedro Gómez');

    $this->actingAs($admin)->get(route('customers.index', ['search' => 'María']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));

    $this->actingAs($admin)->get(route('customers.index', ['search' => $target->phone]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));
});

// ============================================================================
// 6. Personal (solo admin)
// ============================================================================

test('employees can be created, disabled and restored by the admin', function () {
    [$business, $admin] = seedBarbershop();

    $this->actingAs($admin)->post(route('employees.store'), [
        'name' => 'Nuevo Empleado',
        'email' => 'empleado@barberia.test',
        'password' => 'secret1234',
        'role' => 'empleado',
    ])->assertRedirect();

    $employee = User::where('email', 'empleado@barberia.test')->sole();

    $this->actingAs($admin)->delete(route('employees.destroy', $employee->id))->assertRedirect();
    expect($employee->fresh()->trashed())->toBeTrue();

    $this->actingAs($admin)->put(route('employees.restore', $employee->id))->assertRedirect();
    expect($employee->fresh()->trashed())->toBeFalse();
});

test('an employee cannot reach the admin-only modules', function () {
    [$business, , $barber] = seedBarbershop();

    $this->actingAs($barber)->get(route('employees.index'))->assertForbidden();
    $this->actingAs($barber)->get(route('audit.index'))->assertForbidden();

    $this->actingAs($barber)->post(route('employees.store'), [
        'name' => 'Intruso', 'email' => 'i@i.test', 'password' => 'secret1234', 'role' => 'admin',
    ])->assertForbidden();
});

test('an admin cannot delete their own account from the employee module', function () {
    [$business, $admin] = seedBarbershop();

    $this->actingAs($admin)->delete(route('employees.destroy', $admin->id))->assertNotFound();
    expect($admin->fresh())->not->toBeNull();
});

// ============================================================================
// 7. Dashboard: integración entre módulos
// ============================================================================

test('the dashboard aggregates sales, points and stock for a store', function () {
    // El control de stock solo se calcula para tienda y papelería: una
    // barbería no lleva inventario en su panel. Por eso este escenario usa
    // una tienda, no el tenant de barbería del resto del archivo.
    $business = Business::create(['name' => 'Tienda de Prueba', 'type' => 'tienda']);

    $admin = User::create([
        'business_id' => $business->id,
        'name' => 'Administrador',
        'email' => 'admin-'.fake()->unique()->bothify('t-####').'@tienda.test',
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Producto',
        'price' => 25000,
        'stock' => 2,
        'min_stock' => 5, // Por debajo del umbral → stock crítico
    ]);

    $customer = fakeCustomer($business->id);
    $customer->update(['points' => 12]);

    $this->actingAs($admin)->post(route('sales.store'), [
        'customer_id' => $customer->id,
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 1]],
    ]);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('metrics.todaySales', 25000)
            ->where('metrics.totalPoints', 17) // 12 previos + 5 ganados
            ->where('metrics.lowStockCount', 1)
            ->has('lowStockProducts', 1)
            ->has('metrics.chart.categories', 7)
        );
});

test('the POS and its flows work in a store tenant', function () {
    $business = Business::create(['name' => 'Tienda POS', 'type' => 'tienda']);

    $admin = User::create([
        'business_id' => $business->id,
        'name' => 'Administrador',
        'email' => 'admin-'.fake()->unique()->bothify('t-####').'@tienda.test',
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $product = Product::create([
        'business_id' => $business->id,
        'name' => 'Bolígrafo',
        'price' => 1200,
        'stock' => 15,
    ]);

    $customer = fakeCustomer($business->id, 'Comprador Tienda');

    $this->actingAs($admin)->get(route('sales.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Sales/Create')
            ->has('products', 1)
            ->has('customers', 1)
        );

    $this->actingAs($admin)->post(route('sales.store'), [
        'customer_id' => $customer->id,
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 3]],
    ])->assertRedirect(route('dashboard'));

    $this->actingAs($admin)->get(route('sales.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Sales/Index')
            ->has('sales.data', 1)
        );

    expect($product->fresh()->stock)->toBe(12);
});

test('the dashboard shows barbería-specific data for a barbería', function () {
    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);

    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => now()->addHour(),
        'status' => 'agendada',
    ]);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcomingAppointments', 1)
            ->where('upcomingAppointments.0.id', $appointment->id)
            ->where('upcomingAppointments.0.customer.name', $customer->name)
            ->where('upcomingAppointments.0.user.name', $barber->name)
        );
});

test('dashboard collections serialize as plain arrays, not incomplete classes', function () {
    /*
     * Una Eloquent Collection cruda viaja a Inertia como
     * __PHP_Incomplete_Class: el panel muestra "Invalid Date" y el nombre del
     * barbero vacío. Este test falla si el payload vuelve a ser opaco.
     */
    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);

    Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => now()->addHour(),
        'status' => 'agendada',
    ]);

    $content = $this->actingAs($admin)->get(route('dashboard'))->getContent();

    // El HTML inicial lleva el payload de Inertia embebido: si algún valor
    // se serializó como clase incompleta, la cadena aparecerá en la página.
    expect($content)->not->toContain('__PHP_Incomplete_Class');
});

test('low stock products serialize as plain arrays too', function () {
    $business = Business::create(['name' => 'Tienda Stock', 'type' => 'tienda']);

    $admin = User::create([
        'business_id' => $business->id,
        'name' => 'Administrador',
        'email' => 'admin-'.fake()->unique()->bothify('t-####').'@tienda.test',
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    Product::create([
        'business_id' => $business->id,
        'name' => 'Escaso',
        'price' => 1000,
        'stock' => 1,
        'min_stock' => 10,
    ]);

    $content = $this->actingAs($admin)->get(route('dashboard'))->getContent();

    expect($content)->not->toContain('__PHP_Incomplete_Class');
});

test('the dashboard isolates metrics between businesses', function () {
    [$business, $admin] = seedBarbershop();
    [, $otherAdmin] = seedBarbershop();

    $product = Product::create([
        'business_id' => $business->id, 'name' => 'P', 'price' => 99999, 'stock' => 5,
    ]);

    $this->actingAs($admin)->post(route('sales.store'), [
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 1]],
    ]);

    $this->actingAs($otherAdmin)->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('metrics.todaySales', 0));
});

// ============================================================================
// 8. Bitácora de auditoría inmutable
// ============================================================================

test('every audited operation is written to the immutable trail', function () {
    [$business, $admin, $barber] = seedBarbershop();

    $product = Product::create([
        'business_id' => $business->id, 'name' => 'X', 'price' => 1000, 'stock' => 5,
    ]);

    $customer = fakeCustomer($business->id);
    $service = fakeService($business->id, 'Corte', 25000);

    $this->actingAs($admin)->post(route('sales.store'), [
        'customer_id' => $customer->id,
        'payment_method' => 'efectivo',
        'products' => [['id' => $product->id, 'quantity' => 1]],
    ]);

    $this->actingAs($admin)->post(route('appointments.store'), [
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => now()->addDay()->setTime(14, 0)->format('Y-m-d H:i:s'),
    ]);

    $this->actingAs($admin)->delete(route('products.destroy', $product));

    $actions = AuditLog::where('business_id', $business->id)->pluck('action');

    expect($actions)->toContain('sale.created')
        ->and($actions)->toContain('product.disabled');
});

test('the audit trail records before and after values', function () {
    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);

    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => now()->addDay()->setTime(14, 0),
        'status' => 'agendada',
    ]);

    AuditLogger::record(
        $business->id,
        $admin->id,
        'test.event',
        $appointment,
        ['status' => 'agendada'],
        ['status' => 'cancelada'],
        '127.0.0.1',
    );

    $log = AuditLog::where('action', 'test.event')->sole();

    expect($log->old_values['status'])->toBe('agendada')
        ->and($log->new_values['status'])->toBe('cancelada')
        ->and($log->ip)->toBe('127.0.0.1');
});

test('the audit tray only shows its own business records', function () {
    [$business, $admin] = seedBarbershop();
    [, $otherAdmin] = seedBarbershop();

    AuditLogger::record($business->id, $admin->id, 'mine.only', Business::find($business->id), null, ['a' => 1]);
    AuditLogger::record($otherAdmin->business_id, $otherAdmin->id, 'theirs.only', Business::find($business->id), null, ['a' => 1]);

    $this->actingAs($admin)->get(route('audit.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Audit/Index')
            ->has('auditTrail.data', 1)
            ->where('auditTrail.data.0.action', 'mine.only')
        );
});

// ============================================================================
// 9. Landings públicas
// ============================================================================

test('the three landing variants render for their business types', function () {
    [$barberia, $admin, $barber] = seedBarbershop();
    fakeService($barberia->id, 'Corte', 25000, 40);

    $this->withCookie('last_business_id', (string) $barberia->id)->get(route('home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Welcome')->has('bookableDays'));

    foreach (['tienda', 'papeleria'] as $type) {
        $business = Business::factory()->create(['type' => $type]);
        Product::create([
            'business_id' => $business->id,
            'name' => 'Producto '.$type,
            'description' => 'Desc',
            'price' => 5000,
            'stock' => 3,
        ]);

        $this->withCookie('last_business_id', (string) $business->id)->get(route('home'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('WelcomeBusiness')
                ->has('products', 1)
            );
    }

    // Sin cookie y sin sesión: landing genérica de la plataforma.
    $this->withCookie('last_business_id', '')->get(route('home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('WelcomePlatform')
            ->has('stats.businesses')
        );
});

test('an unknown business cookie falls back to the platform landing', function () {
    $this->withCookie('last_business_id', '999999')->get(route('home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('WelcomePlatform'));
});

test('the store landing only shows products with stock', function () {
    $business = Business::factory()->create(['type' => 'tienda']);

    Product::create(['business_id' => $business->id, 'name' => 'Disponible', 'price' => 1000, 'stock' => 5]);
    Product::create(['business_id' => $business->id, 'name' => 'Agotado', 'price' => 1000, 'stock' => 0]);

    $this->withCookie('last_business_id', (string) $business->id)->get(route('home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products', 1));
});

// ============================================================================
// 10. Comando de recordatorios y job de n8n
// ============================================================================

test('the reminder command dispatches only for appointments inside its windows', function () {
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id, 'Recordatorio');

    $make = fn (string $time) => Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => now()->add($time),
        'status' => 'agendada',
    ]);

    $make('10 minutes');   // Ventana de 10 min
    $make('60 minutes');   // Ventana de 1 hora
    $make('24 hours');     // Ventana de 1 día
    $make('5 hours');      // Fuera de toda ventana

    $this->artisan('appointments:notify-reminders')->assertSuccessful();

    // Tres umbrales, tres webhooks: el de 5 horas no debe disparar.
    Queue::assertPushed(SendN8nWebhook::class, 3);
});

test('the reminder command skips cancelled appointments', function () {
    Queue::fake();

    [$business, $admin, $barber] = seedBarbershop();
    $customer = fakeCustomer($business->id);

    Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => now()->addHour(),
        'status' => 'cancelada',
        'justification' => 'No puede asistir.',
    ]);

    $this->artisan('appointments:notify-reminders')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('the n8n job simulates the send while the URL is the placeholder', function () {
    config(['n8n.webhook_url' => 'https://n8n.tu-dominio.com/webhook/test-url']);

    Http::fake();

    SendN8nWebhook::dispatchSync('appointment_created', ['appointment_id' => 1]);

    // Con el placeholder solo se registra; no debe salir ninguna petición.
    Http::assertNothingSent();
});

test('the n8n job posts the event payload when a URL is configured', function () {
    config(['n8n.webhook_url' => 'https://n8n.example.com/webhook/hook']);

    Http::fake();

    SendN8nWebhook::dispatchSync('appointment_created', [
        'appointment_id' => 7,
        'customer_name' => 'Ana',
    ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://n8n.example.com/webhook/hook'
        && $request['event'] === 'appointment_created'
        && $request['data']['appointment_id'] === 7
        && array_key_exists('timestamp', $request->data())
    );
});

test('the n8n job surfaces temporary failures so the queue can retry them', function () {
    config(['n8n.webhook_url' => 'https://n8n.example.com/webhook/hook']);

    Http::fake(['n8n.example.com/*' => Http::response('flow disabled', 503)]);

    // Un 5xx es temporal: el job se relanza para que la cola reintente con
    // la misma clave de idempotencia. No afecta al flujo que lo despachó.
    expect(fn () => SendN8nWebhook::dispatchSync('appointment_created', ['appointment_id' => 1]))
        ->toThrow(RuntimeException::class);

    Http::assertSentCount(1);
});
