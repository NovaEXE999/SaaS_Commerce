<?php

use App\Models\Business;
use App\Models\Customer;

test('the phone normalization command previews changes without persisting them', function () {
    $business = Business::factory()->create();
    $customer = Customer::create([
        'business_id' => $business->id,
        'name' => 'Cliente con celular',
        'phone' => '3001234567',
    ]);

    $this->artisan('customers:normalize-phones')
        ->expectsOutput('Cambios propuestos: 1')
        ->assertSuccessful();

    expect($customer->fresh()->phone)->toBe('3001234567');
});

test('the phone normalization command persists E.164 phones when applied', function () {
    $business = Business::factory()->create();
    $local = Customer::create([
        'business_id' => $business->id,
        'name' => 'Celular local',
        'phone' => '3001234567',
    ]);
    $international = Customer::create([
        'business_id' => $business->id,
        'name' => 'Celular internacional',
        'phone' => '+57 300 765 4321',
    ]);

    $this->artisan('customers:normalize-phones', ['--apply' => true])
        ->assertSuccessful();

    expect($local->fresh()->phone)->toBe('+573001234567')
        ->and($international->fresh()->phone)->toBe('+573007654321');
});

test('the phone normalization command refuses to apply when two customers collide', function () {
    $business = Business::factory()->create();
    $first = Customer::create([
        'business_id' => $business->id,
        'name' => 'Primero',
        'phone' => '3001234567',
    ]);
    $second = Customer::create([
        'business_id' => $business->id,
        'name' => 'Segundo',
        'phone' => '+573001234567',
    ]);

    $this->artisan('customers:normalize-phones', ['--apply' => true])
        ->expectsOutputToContain('Colisiones: 1')
        ->assertFailed();

    expect($first->fresh()->phone)->toBe('3001234567')
        ->and($second->fresh()->phone)->toBe('+573001234567');
});
