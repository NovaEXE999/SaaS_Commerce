<?php

use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

test('an internal booking cannot claim an occupied slot', function () {
    Event::fake();
    Queue::fake();

    $business = Business::factory()->create(['type' => 'barberia']);
    $user = User::factory()->create(['business_id' => $business->id]);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $firstCustomer = Customer::create(['business_id' => $business->id, 'name' => 'Primero']);
    $secondCustomer = Customer::create(['business_id' => $business->id, 'name' => 'Segundo']);
    $service = Service::create([
        'business_id' => $business->id,
        'name' => 'Corte',
        'price' => 25000,
        'duration_minutes' => 30,
    ]);
    $startTime = CarbonImmutable::today()->addDay()->setTime(14, 0);

    $this->actingAs($user)->post(route('appointments.store'), [
        'customer_id' => $firstCustomer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => $startTime->toDateTimeString(),
    ])->assertRedirect();

    $this->actingAs($user)->from(route('appointments.index'))->post(route('appointments.store'), [
        'customer_id' => $secondCustomer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => $startTime->toDateTimeString(),
    ])->assertRedirect(route('appointments.index'))
        ->assertSessionHasErrors('start_time');

    expect(Appointment::where('business_id', $business->id)->count())->toBe(1);
});

test('an internal local appointment time is matched against slots in the business timezone', function () {
    Event::fake();
    Queue::fake();

    $business = Business::factory()->create([
        'type' => 'barberia',
        'settings' => ['timezone' => 'America/Bogota'],
    ]);
    $user = User::factory()->create(['business_id' => $business->id]);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = Customer::create(['business_id' => $business->id, 'name' => 'Cliente local']);
    $service = Service::create(['business_id' => $business->id, 'name' => 'Corte', 'price' => 25000]);
    $localStart = CarbonImmutable::now('America/Bogota')->next(CarbonImmutable::MONDAY)->setTime(14, 0);

    $this->actingAs($user)->post(route('appointments.store'), [
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'start_time' => $localStart->format('Y-m-d H:i:s'),
    ])->assertRedirect();

    $this->assertDatabaseHas('appointments', [
        'business_id' => $business->id,
        'start_time' => $localStart->setTimezone('UTC')->format('Y-m-d H:i:s'),
    ]);
});

test('a public booking reuses its customer phone within the same business', function () {
    Event::fake();
    Queue::fake();

    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $firstStart = CarbonImmutable::today()->addDay()->setTime(14, 0);
    $secondStart = $firstStart->addMinutes(30);

    foreach ([$firstStart, $secondStart] as $startTime) {
        $this->post(route('public-booking.store'), [
            'business_id' => $business->id,
            'customer_name' => 'David Ramírez',
            'customer_phone' => '3007654321',
            'user_id' => $barber->id,
            'start_time' => $startTime->toDateTimeString(),
        ])->assertRedirect();
    }

    expect(Customer::where('business_id', $business->id)->where('phone', '+573007654321')->count())->toBe(1);
});
