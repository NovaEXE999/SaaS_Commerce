<?php

use App\Console\Commands\NotifyAppointmentReminders;
use App\Jobs\SendN8nWebhook;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

test('reminder dispatches use a stable idempotency key for each appointment and threshold', function () {
    Queue::fake();

    $business = Business::factory()->create(['type' => 'barberia']);
    $barber = User::factory()->create(['business_id' => $business->id]);
    $customer = Customer::create([
        'business_id' => $business->id,
        'name' => 'Cliente recordatorio',
        'phone' => '3001234567',
    ]);
    $appointment = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => CarbonImmutable::now()->addHour(),
        'status' => 'agendada',
    ]);

    $this->artisan(NotifyAppointmentReminders::class)->assertSuccessful();

    Queue::assertPushed(SendN8nWebhook::class, function (SendN8nWebhook $job) use ($appointment): bool {
        return $job->event === '1_hour_reminder'
            && $job->idempotencyKey === "appointment:{$appointment->id}:1_hour_reminder";
    });
});
