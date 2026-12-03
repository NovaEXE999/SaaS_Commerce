<?php

use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

test('completing an appointment creates its sale, points, and audit records together', function () {
    Event::fake();
    Queue::fake();

    $business = Business::factory()->create(['type' => 'barberia']);
    $admin = User::factory()->create(['business_id' => $business->id, 'role' => 'admin']);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = Customer::create([
        'business_id' => $business->id,
        'name' => 'Cliente de prueba',
        'points' => 0,
    ]);
    $service = Service::create([
        'business_id' => $business->id,
        'name' => 'Corte premium',
        'price' => 10000,
    ]);
    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'price' => $service->price,
        'start_time' => CarbonImmutable::today()->addDay()->setTime(14, 0),
        'status' => 'agendada',
    ]);

    $this->actingAs($admin)->put(route('appointments.status', $appointment), [
        'status' => 'completada',
        'payment_method' => 'efectivo',
        'cash_received' => 20000,
    ])->assertRedirect();

    $this->assertDatabaseHas('sales', [
        'appointment_id' => $appointment->id,
        'customer_id' => $customer->id,
        'total_amount' => 10000,
    ]);
    $this->assertDatabaseHas('financial_movements', [
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'type' => 'service_sale',
        'direction' => 'income',
        'amount' => 10000,
        'metadata->cash_received' => 20000,
        'metadata->change_due' => 10000,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'business_id' => $business->id,
        'actor_id' => $admin->id,
        'action' => 'appointment.status_changed',
    ]);
    expect($appointment->fresh()->status)->toBe('completada')
        ->and($customer->fresh()->points)->toBe(2);
});
