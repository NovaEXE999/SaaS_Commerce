<?php

namespace App\Http\Controllers;

use App\Actions\BookAppointment;
use App\Actions\CompleteAppointment;
use App\Events\TurnUpdated;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentStatusRequest;
use App\Jobs\SendN8nWebhook;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Services\CashDrawer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AppointmentController extends Controller
{
    /**
     * Panel de control de Citas para los barberos/admins.
     */
    public function index(Request $request, CashDrawer $cashDrawer)
    {
        $businessId = $request->user()->business_id;

        // Agenda paginada con búsqueda (antes: get() sin cota ni filtros).
        $appointments = Appointment::with(['customer:id,name', 'user:id,name', 'service:id,name,price'])
            ->where('business_id', $businessId)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->trim();
                $query->where(function ($q) use ($search) {
                    $q->where('status', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('start_time', 'asc')
            ->paginate(15)
            ->withQueryString();

        // Cargamos todos los usuarios que pueden ser barberos
        $barbers = User::where('business_id', $businessId)
            ->select('id', 'name')
            ->orderBy('name')
            ->limit(100)
            ->get();
        // Catálogo de servicios con precio para el agendamiento
        $services = Service::where('business_id', $businessId)
            ->select('id', 'name', 'price')
            ->orderBy('name')
            ->limit(200)
            ->get();
        $cashRegister = $cashDrawer->current($request->user()->business);

        return Inertia::render('Appointments/Index', [
            'appointments' => $appointments,
            'barbers' => $barbers,
            'services' => $services,
            'cashRegister' => $cashRegister === null ? null : [
                'id' => $cashRegister->id,
                'expected_amount' => $cashDrawer->expectedAmount($cashRegister),
            ],
            'filters' => $request->only('search'),
        ]);
    }

    /**
     * Agendar una nueva cita.
     */
    public function store(StoreAppointmentRequest $request, BookAppointment $bookAppointment)
    {
        $businessId = $request->user()->business_id;

        $validated = $request->validated();

        // El servicio debe pertenecer al negocio (el precio se congela en la cita)
        $service = Service::where('business_id', $businessId)
            ->findOrFail($validated['service_id']);

        $appointment = $bookAppointment->execute(
            $request->user()->business,
            (int) $validated['user_id'],
            (int) $validated['customer_id'],
            null,
            null,
            $service,
            $validated['start_time'],
        );

        // Emitir evento por WebSockets para actualizar pantallas si la cita es para hoy.
        // Best-effort: si el servidor Reverb no está disponible, la cita igual queda creada.
        try {
            broadcast(new TurnUpdated($request->user()->business_id, $appointment->load('customer', 'user')));
        } catch (\Exception $e) {
            Log::warning('[Appointments] No se pudo emitir TurnUpdated (¿Reverb detenido?).', [
                'appointment_id' => $appointment->id,
                'business_id' => $appointment->business_id,
                'error' => $e->getMessage(),
            ]);
        }

        // Disparar Webhook hacia n8n para orquestar recordatorios/notificaciones por WhatsApp o email
        SendN8nWebhook::dispatch('appointment_created', [
            'appointment_id' => $appointment->id,
            'customer_name' => $appointment->customer->name,
            'customer_phone' => $appointment->customer->phone ?? 'N/A',
            'start_time' => $appointment->start_time,
            'business_id' => $appointment->business_id,
        ]);

        return redirect()->back()->with('success', 'Cita agendada.');
    }

    /**
     * Actualizar estado de la cita (Cancelar, Reagendar, Completar, Adelantar)
     */
    public function updateStatus(UpdateAppointmentStatusRequest $request, Appointment $appointment, CompleteAppointment $completeAppointment, CashDrawer $cashDrawer)
    {
        $validated = $request->validated();
        $cashReceived = null;

        if ($validated['status'] === 'completada' && $validated['payment_method'] === 'efectivo') {
            $cashReceived = $request->filled('cash_received')
                ? (float) $validated['cash_received']
                : (float) $appointment->price;
            $changeDue = $cashReceived - (float) $appointment->price;

            if ($changeDue < 0) {
                throw ValidationException::withMessages([
                    'cash_received' => 'El efectivo recibido debe cubrir el valor total del servicio.',
                ]);
            }

            $cashRegister = $cashDrawer->current($request->user()->business);

            if ($cashRegister !== null && $changeDue > $cashDrawer->expectedAmount($cashRegister)) {
                throw ValidationException::withMessages([
                    'cash_received' => 'La caja no tiene efectivo suficiente para entregar ese cambio.',
                ]);
            }
        }

        $appointment = $completeAppointment->execute(
            $appointment->id,
            $request->user()->business_id,
            $request->user()->id,
            $validated['status'],
            $validated['justification'] ?? null,
            $validated['client_approved'] ?? null,
            $validated['payment_method'] ?? null,
            $cashReceived,
            $request->ip(),
        );

        // Disparar WebSocket al Televisor y app web de clientes (best-effort).
        try {
            broadcast(new TurnUpdated($appointment->business_id, $appointment->load('customer', 'user')));
        } catch (\Exception $e) {
            Log::warning('[Appointments] No se pudo emitir TurnUpdated (¿Reverb detenido?).', [
                'appointment_id' => $appointment->id,
                'business_id' => $appointment->business_id,
                'error' => $e->getMessage(),
            ]);
        }

        // Avisar a n8n para cambios importantes (cancelaciones o reagendamientos)
        if (in_array($validated['status'], ['cancelada', 'reagendada'])) {
            SendN8nWebhook::dispatch('appointment_status_changed', [
                'appointment_id' => $appointment->id,
                'status' => $validated['status'],
                'customer_name' => $appointment->customer->name,
                'customer_phone' => $appointment->customer->phone ?? 'N/A',
                'justification' => $validated['justification'] ?? null,
            ]);
        }

        return redirect()->back()->with('success', 'Estado de la cita actualizado correctamente.');
    }

    /**
     * Vista Pública del Turnero para la Barbería (Televisor)
     */
    public function turnScreen(Request $request)
    {
        $businessId = $request->user()->business_id;

        $currentAppointments = Appointment::with(['customer', 'user'])
            ->where('business_id', $businessId)
            ->whereIn('status', ['agendada', 'adelantada'])
            ->orderBy('start_time', 'asc')
            ->limit(6)
            ->get();

        return Inertia::render('Appointments/TurnScreen', [
            'businessId' => $businessId,
            'initialAppointments' => $currentAppointments,
        ]);
    }
}
