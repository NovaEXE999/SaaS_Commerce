<?php

namespace App\Actions;

use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Service;
use App\Services\BookingAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookAppointment
{
    public function __construct(private BookingAvailability $availability) {}

    public function execute(
        Business $business,
        int $professionalId,
        ?int $customerId,
        ?string $customerName,
        ?string $customerPhone,
        ?Service $service,
        string $requestedStart,
        bool $clientApproved = false,
    ): Appointment {
        $requestedStart = CarbonImmutable::parse(
            $requestedStart,
            $this->availability->timezoneFor($business),
        );

        return DB::transaction(function () use ($business, $professionalId, $customerId, $customerName, $customerPhone, $service, $requestedStart, $clientApproved): Appointment {
            $timezone = $this->availability->timezoneFor($business);
            $localDate = $requestedStart->setTimezone($timezone);

            // The composite index locks this professional's whole local day,
            // including the insertion gap for a simultaneous reservation.
            Appointment::query()
                ->where('business_id', $business->id)
                ->where('user_id', $professionalId)
                ->whereBetween('start_time', [
                    $localDate->startOfDay()->setTimezone('UTC'),
                    $localDate->endOfDay()->setTimezone('UTC'),
                ])
                ->lockForUpdate()
                ->get(['id']);

            $slots = $this->availability->slotsFor($business, $professionalId, $requestedStart, $service);
            $isAvailable = collect($slots)->contains(
                fn (array $slot): bool => CarbonImmutable::parse($slot['value'])->equalTo($requestedStart),
            );

            if (! $isAvailable) {
                throw ValidationException::withMessages([
                    'start_time' => 'Ese horario acaba de ocuparse. Elige otro disponible.',
                ]);
            }

            $customer = $customerId === null
                ? $this->findOrCreateCustomer($business, $customerName, $customerPhone)
                : Customer::where('business_id', $business->id)->lockForUpdate()->findOrFail($customerId);

            return Appointment::create([
                'business_id' => $business->id,
                'customer_id' => $customer->id,
                'user_id' => $professionalId,
                'service_id' => $service?->id,
                'price' => $service?->price ?? 0,
                'start_time' => $requestedStart,
                'status' => 'agendada',
                'client_approved' => $clientApproved,
            ]);
        }, 3);
    }

    private function findOrCreateCustomer(Business $business, ?string $name, ?string $phone): Customer
    {
        $customer = Customer::where('business_id', $business->id)
            ->where('phone', $phone)
            ->lockForUpdate()
            ->first();

        if ($customer !== null) {
            return $customer;
        }

        return Customer::create([
            'business_id' => $business->id,
            'name' => $name,
            'phone' => $phone,
            'points' => 0,
        ]);
    }
}
