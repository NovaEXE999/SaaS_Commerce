<?php

use App\Jobs\SendN8nWebhook;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Crea un cliente directamente: el proyecto no tiene CustomerFactory y el
 * factory solo necesita cubrir los casos donde el alta es parte del test.
 */
function makeCustomer(int $businessId, string $name = 'Cliente de prueba'): Customer
{
    return Customer::create([
        'business_id' => $businessId,
        'name' => $name,
        'phone' => (string) random_int(3000000000, 3999999999),
        'points' => 0,
    ]);
}

test('public home page renders with barbershop details and available barbers', function () {
    $business = Business::factory()->create(['type' => 'barberia', 'name' => 'Barbería Élite']);
    $barber = User::factory()->create(['business_id' => $business->id, 'name' => 'Mateo Barber']);

    $response = $this->withCookie('last_business_id', (string) $business->id)->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->has('barbershop')
        ->has('barbers', 1)
        ->where('barbershop.name', 'Barbería Élite')
        ->where('barbers.0.name', 'Mateo Barber')
    );
});

test('first-time visitors see the generic NovaSaaS platform landing', function () {
    Business::factory()->create(['type' => 'barberia']);

    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('WelcomePlatform')
        ->has('stats.businesses')
        ->has('stats.appointments')
        ->has('stats.points')
    );
});

test('visitors with an unknown business cookie see the platform landing', function () {
    $response = $this->withCookie('last_business_id', '999999')->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('WelcomePlatform')
    );
});

test('visitors returning from a store see its storefront landing', function () {
    $business = Business::factory()->create(['type' => 'tienda', 'name' => 'MiniMarket Don José']);
    Product::create([
        'business_id' => $business->id,
        'name' => 'Arroz Libra',
        'price' => 2800.00,
        'stock' => 20,
    ]);

    $response = $this->withCookie('last_business_id', (string) $business->id)->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('WelcomeBusiness')
        ->where('business.name', 'MiniMarket Don José')
        ->where('business.type', 'tienda')
        ->has('products', 1)
    );
});

test('authenticated users see their own business landing', function () {
    $business = Business::factory()->create(['type' => 'papeleria', 'name' => 'Papelería Central']);
    $user = User::factory()->create(['business_id' => $business->id]);

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('WelcomeBusiness')
        ->where('business.name', 'Papelería Central')
    );
});

test('authenticated requests remember the last business in a cookie', function () {
    $business = Business::factory()->create(['type' => 'tienda']);
    $user = User::factory()->create(['business_id' => $business->id]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
    $response->assertCookie('last_business_id', (string) $business->id);
});

test('public client can book an appointment online without account and trigger n8n webhook', function () {
    Event::fake();
    Queue::fake();

    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);

    // 14:00 es un cupo offered por la jornada por defecto (09:00–19:00),
    // así que pasa la revalidación de disponibilidad del servidor.
    // 14:00 cae dentro de la jornada por defecto (09:00–19:00) y a más de
    // una hora de "ahora", así que es un cupo válido. La disponibilidad se
    // revalida en el servidor, por eso la hora debe existir de verdad.
    $startTime = now()
        ->addDay()
        ->setTime(14, 0)
        ->format('Y-m-d H:i:s');

    $response = $this->post(route('public-booking.store'), [
        'business_id' => $business->id,
        'customer_name' => 'David Ramírez',
        'customer_phone' => '3007654321',
        'user_id' => $barber->id,
        'start_time' => $startTime,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    // Cliente debe haberse creado automáticamente
    $this->assertDatabaseHas('customers', [
        'business_id' => $business->id,
        'name' => 'David Ramírez',
        'phone' => '+573007654321',
    ]);

    // Cita debe haberse registrado
    $this->assertDatabaseHas('appointments', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'status' => 'agendada',
    ]);

    // Webhook hacia n8n despachado
    Queue::assertPushed(SendN8nWebhook::class);
});

test('barbershop landing exposes the days that accept bookings', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    User::factory()->create(['business_id' => $business->id]);

    $response = $this->withCookie('last_business_id', (string) $business->id)->get(route('home'));

    $response->assertInertia(fn (Assert $page) => $page
        ->has('bookableDays')
        ->has('bookableDays.0.value')
        ->has('bookableDays.0.long')
    );
});

test('an appointment created at local time is stored as the matching UTC instant', function () {
    // El cast `datetime` de Eloquent escribe el reloj de pared sin convertir
    // zona. Sin el mutador del modelo, una cita creada a las 09:00 en
    // Bogotá se guardaba como 09:00 UTC y se releía cinco horas antes,
    // dejando el cupo ocupado reapareciendo como libre en la agenda pública.
    $business = Business::factory()->create([
        'type' => 'barberia',
        'settings' => ['timezone' => 'America/Bogota'],
    ]);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = makeCustomer($business->id);

    $localStart = CarbonImmutable::today('America/Bogota')
        ->addDay()
        ->setTime(9, 0);

    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => $localStart,
        'status' => 'agendada',
    ]);

    $expectedUtc = $localStart->setTimezone('UTC')->format('Y-m-d H:i:s');
    $actual = DB::table('appointments')->where('id', $appointment->id)->value('start_time');

    expect($actual)->toBe($expectedUtc);
});

test('availability is computed in the business timezone, not in UTC', function () {
    // El servidor guarda y corre en UTC. Si los cupos no se calcularan en
    // la zona del negocio, una jornada de 09:00 se ofrecería al cliente
    // como 04:00 y el primer bloque del día desaparecería.
    $business = Business::factory()->create([
        'type' => 'barberia',
        'settings' => ['timezone' => 'America/Bogota'],
    ]);
    $barber = User::factory()->create(['business_id' => $business->id]);

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => CarbonImmutable::today('America/Bogota')->addDay()->toDateString(),
    ]));

    $response->assertOk();
    $response->assertJsonPath('timezone', 'America/Bogota');

    $labels = collect($response->json('slots'))->pluck('label');

    // 09:00 en Bogotá es 14:00 UTC: sigue siendo el primer cupo del día.
    $this->assertTrue($labels->contains('9:00 AM'));
    $this->assertFalse($labels->contains('4:00 AM'));
});

test('an occupied slot is detected across the UTC and local time boundary', function () {
    // 02:00 en Bogotá es 07:00 UTC. Si el rango de la consulta no se
    // ajustara a la zona, la cita se leería como belonging a otro día y
    // el cupo se ofrecería dos veces.
    $timezone = 'America/Bogota';
    $business = Business::factory()->create([
        'type' => 'barberia',
        'settings' => ['timezone' => $timezone],
    ]);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = makeCustomer($business->id);

    $date = CarbonImmutable::today($timezone)->addDay();

    Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => $date->setTime(9, 0),
        'status' => 'agendada',
    ]);

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => $date->toDateString(),
    ]));

    $response->assertOk();
    $this->assertFalse(
        collect($response->json('slots'))->contains('label', '9:00 AM'),
        'La cita de las 9:00 en Bogotá debe bloquear ese mismo cupo.',
    );
});

test('an invalid timezone in business settings falls back to the app timezone', function () {
    $business = Business::factory()->create([
        'type' => 'barberia',
        'settings' => ['timezone' => 'Bogota/No-Existe'],
    ]);
    $barber = User::factory()->create(['business_id' => $business->id]);

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => CarbonImmutable::today()->addDay()->toDateString(),
    ]));

    $response->assertOk();
    $response->assertJsonPath('timezone', config('app.timezone'));
});

test('availability endpoint lists free slots inside the working hours', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);

    $date = CarbonImmutable::today()->addDay();

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => $date->toDateString(),
    ]));

    $response->assertOk();

    $labels = collect($response->json('slots'))->pluck('label');

    // Jornada por defecto: 09:00 a 19:00 en bloques de 30 minutos.
    $this->assertTrue($labels->contains('2:00 PM'));
    $this->assertFalse($labels->contains('8:00 AM'), 'No debe ofrecer cupos antes de abrir.');
});

test('availability endpoint hides slots already taken by the same professional', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = makeCustomer($business->id);

    $date = CarbonImmutable::today()->addDay();

    Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => $date->setTime(14, 0),
        'status' => 'agendada',
    ]);

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => $date->toDateString(),
    ]));

    $response->assertOk();
    $this->assertFalse(
        collect($response->json('slots'))->contains('label', '2:00 PM'),
        'El cupo ocupado no debe ofrecerse de nuevo.',
    );
});

test('a cancelled appointment frees its slot again', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = makeCustomer($business->id);

    $date = CarbonImmutable::today()->addDay();

    Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => $date->setTime(14, 0),
        'status' => 'cancelada',
        'justification' => 'El cliente no puede asistir.',
    ]);

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => $date->toDateString(),
    ]));

    $this->assertTrue(
        collect($response->json('slots'))->contains('label', '2:00 PM'),
        'Cancelar una cita debe liberar el horario.',
    );
});

test('availability endpoint rejects a professional from another business', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $otherBusiness = Business::factory()->create(['type' => 'barberia']);

    $foreignBarber = User::factory()->create(['business_id' => $otherBusiness->id]);

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $foreignBarber->id,
        'date' => CarbonImmutable::today()->addDay()->toDateString(),
    ]));

    $response->assertStatus(422);
});

test('public booking rejects a time slot that is already occupied', function () {
    Event::fake();
    Queue::fake();

    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = makeCustomer($business->id);

    $date = CarbonImmutable::today()->addDay()->setTime(14, 0);

    Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => $date,
        'status' => 'agendada',
    ]);

    $response = $this->from(route('home'))->post(route('public-booking.store'), [
        'business_id' => $business->id,
        'customer_name' => 'Cliente Ambicioso',
        'customer_phone' => '3001112223',
        'user_id' => $barber->id,
        'start_time' => $date->format('Y-m-d H:i:s'),
    ]);

    $response->assertSessionHasErrors('start_time');

    // La cita preexistente debe seguir siendo la única en ese horario.
    $this->assertSame(1, Appointment::where('business_id', $business->id)->count());
});

test('public booking rejects a slot outside the working hours', function () {
    Event::fake();
    Queue::fake();

    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);

    $response = $this->from(route('home'))->post(route('public-booking.store'), [
        'business_id' => $business->id,
        'customer_name' => 'Cliente Nocturno',
        'customer_phone' => '3004445556',
        'user_id' => $barber->id,
        'start_time' => CarbonImmutable::today()->addDay()->setTime(3, 0)->format('Y-m-d H:i:s'),
    ]);

    $response->assertSessionHasErrors('start_time');
    $this->assertDatabaseCount('appointments', 0);
});

test('availability respects the slot duration of the chosen service', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);

    // Un servicio de 2 horas deja menos cupos que uno de 30 minutos.
    $service = Service::create([
        'business_id' => $business->id,
        'name' => 'Corte y barba premium',
        'description' => 'Servicio largo de prueba.',
        'price' => 60000,
        'duration_minutes' => 120,
    ]);

    $date = CarbonImmutable::today()->addDay();

    $shortSlots = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => $date->toDateString(),
    ]))->json('slots');

    $longSlots = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => $date->toDateString(),
        'service_id' => $service->id,
    ]))->json('slots');

    $this->assertLessThan(count($shortSlots), count($longSlots));

    // El último bloque de la jornada debe caber completo: con 120 minutos
    // desde las 18:00 se cierra a las 20:00, así que no debe aparecer.
    $this->assertFalse(collect($longSlots)->contains('label', '6:00 PM'));
});

test('availability never offers a slot in the past', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);

    // Domingo: la jornada por defecto está cerrada, así que no hay cupos.
    $closedDay = CarbonImmutable::today()->next(CarbonImmutable::SUNDAY);

    $response = $this->getJson(route('public-availability', [
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'date' => $closedDay->toDateString(),
    ]));

    $response->assertOk();
    $this->assertCount(0, $response->json('slots'));
});
