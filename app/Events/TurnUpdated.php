<?php

namespace App\Events;

use App\Models\Appointment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Avisa a la pantalla de turnos de un negocio que su agenda cambió.
 *
 * El canal es privado: solo los usuarios autenticados del mismo negocio
 * pueden suscribirse (ver routes/channels.php). Además, el payload se
 * limita al id y al estado de la cita para no transmitir datos personales
 * del cliente (teléfono, identificación, precio, justificación) por el
 * WebSocket. La pantalla recarga la información que necesita por Inertia.
 */
class TurnUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $businessId;

    public ?int $appointmentId;

    public ?string $status;

    public function __construct(int $businessId, Appointment|int|null $appointment = null)
    {
        $this->businessId = $businessId;
        $this->appointmentId = $appointment instanceof Appointment
            ? (int) $appointment->getKey()
            : $appointment;
        $this->status = $appointment instanceof Appointment
            ? $appointment->status
            : null;
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('business.'.$this->businessId.'.turns'),
        ];
    }

    /**
     * Datos mínimos que viajan por WebSocket.
     *
     * @return array{appointment_id?: int, status?: string}
     */
    public function broadcastWith(): array
    {
        return array_filter([
            'appointment_id' => $this->appointmentId,
            'status' => $this->status,
        ], fn (mixed $value): bool => $value !== null);
    }
}
