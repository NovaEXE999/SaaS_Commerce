<?php

use App\Events\TurnUpdated;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Broadcast;

test('turn updates use a private channel and omit customer PII from the payload', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = Customer::create([
        'business_id' => $business->id,
        'name' => 'Cliente Privado',
        'phone' => '3009998877',
        'identification' => 'CC-998877',
    ]);
    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => now()->addDay(),
        'status' => 'agendada',
        'justification' => 'dato interno que no debe viajar',
    ]);

    $event = new TurnUpdated($business->id, $appointment->load('customer', 'user'));
    $channels = $event->broadcastOn();

    expect($channels)->toHaveCount(1)
        ->and($channels[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($channels[0]->name)->toBe("private-business.{$business->id}.turns");

    $payload = $event->broadcastWith();

    expect($payload)->toBe([
        'appointment_id' => $appointment->id,
        'status' => 'agendada',
    ]);

    $serialized = json_encode($payload, JSON_THROW_ON_ERROR);

    expect($serialized)
        ->not->toContain($customer->phone)
        ->not->toContain($customer->identification)
        ->not->toContain('dato interno que no debe viajar');
});

test('only users of the same business can subscribe to its turn channel', function () {
    $business = Business::factory()->create(['type' => 'barberia']);
    $owner = User::factory()->create(['business_id' => $business->id]);
    $foreign = User::factory()->create([
        'business_id' => Business::factory()->create(['type' => 'barberia'])->id,
    ]);

    // El driver `null` de PHPUnit no autoriza canales, así que se usa el
    // driver de Reverb con credenciales de prueba. La respuesta de auth se
    // calcula localmente, sin abrir conexión.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);

    Broadcast::purge();
    require base_path('routes/channels.php');

    $channel = "private-business.{$business->id}.turns";

    $this->actingAs($owner)->post('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => $channel,
    ])->assertOk()->assertJsonStructure(['auth']);

    $this->actingAs($foreign)->post('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => $channel,
    ])->assertForbidden();
});

test('guests cannot subscribe to a turn channel', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);

    Broadcast::purge();
    require base_path('routes/channels.php');

    $this->post('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => 'private-business.1.turns',
    ])->assertForbidden();
});
