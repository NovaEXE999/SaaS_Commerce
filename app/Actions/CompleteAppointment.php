<?php

namespace App\Actions;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\FinancialMovement;
use App\Models\Sale;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CompleteAppointment
{
    public function execute(
        int $appointmentId,
        int $businessId,
        int $actorId,
        string $status,
        ?string $justification,
        ?bool $clientApproved,
        ?string $paymentMethod,
        ?float $cashReceived,
        ?string $ip,
    ): Appointment {
        $appointment = DB::transaction(function () use ($appointmentId, $businessId, $actorId, $status, $justification, $clientApproved, $paymentMethod, $cashReceived, $ip): Appointment {
            $appointment = Appointment::where('business_id', $businessId)
                ->lockForUpdate()
                ->findOrFail($appointmentId);

            if (in_array($appointment->status, ['cancelada', 'completada'], true)) {
                abort(422, 'La cita ya está cerrada y no puede cambiarse sin un flujo de reapertura o devolución.');
            }

            $previousStatus = $appointment->status;

            $appointment->update([
                'status' => $status,
                'justification' => $justification ?? $appointment->justification,
                'client_approved' => $clientApproved ?? $appointment->client_approved,
            ]);

            if ($status === 'completada' && (float) $appointment->price > 0) {
                $sale = Sale::where('appointment_id', $appointment->id)
                    ->lockForUpdate()
                    ->first();

                if ($sale === null) {
                    $sale = Sale::create([
                        'business_id' => $appointment->business_id,
                        'user_id' => $appointment->user_id,
                        'appointment_id' => $appointment->id,
                        'customer_id' => $appointment->customer_id,
                        'total_amount' => $appointment->price,
                        'payment_method' => $paymentMethod,
                    ]);

                    FinancialMovement::create([
                        'business_id' => $sale->business_id,
                        'actor_id' => $actorId,
                        'type' => 'service_sale',
                        'direction' => 'income',
                        'amount' => $sale->total_amount,
                        'description' => "Ingreso por cita #{$appointment->id}",
                        'reference_type' => $sale->getMorphClass(),
                        'reference_id' => $sale->id,
                        'metadata' => array_filter([
                            'payment_method' => $sale->payment_method,
                            'cash_received' => $cashReceived,
                            'change_due' => $cashReceived === null ? null : $cashReceived - (float) $sale->total_amount,
                        ], fn ($value) => $value !== null),
                        'transacted_at' => $sale->created_at,
                    ]);

                    $customer = Customer::where('business_id', $appointment->business_id)
                        ->lockForUpdate()
                        ->find($appointment->customer_id);

                    if ($customer !== null) {
                        $pointsEarned = (int) floor((float) $appointment->price / 5000);

                        if ($pointsEarned > 0) {
                            $customer->increment('points', $pointsEarned);
                        }
                    }

                    AuditLogger::record(
                        $appointment->business_id,
                        $actorId,
                        'sale.created',
                        $sale,
                        null,
                        [
                            'total_amount' => $appointment->price,
                            'payment_method' => $paymentMethod,
                            'cash_received' => $cashReceived,
                            'appointment_id' => $appointment->id,
                        ],
                        $ip,
                    );
                }
            }

            AuditLogger::record(
                $appointment->business_id,
                $actorId,
                'appointment.status_changed',
                $appointment,
                ['status' => $previousStatus],
                ['status' => $status, 'justification' => $justification],
                $ip,
            );

            return $appointment;
        }, 3);

        if ($status === 'completada') {
            Cache::forget("dashboard:{$appointment->business_id}");
        }

        return $appointment;
    }
}
