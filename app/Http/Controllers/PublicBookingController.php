<?php

namespace App\Http\Controllers;

use App\Events\TurnUpdated;
use App\Jobs\SendN8nWebhook;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingAvailability;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class PublicBookingController extends Controller
{
    /**
     * Muestra la página pública según el contexto:
     * - Usuario autenticado: landing de su propio negocio.
     * - Invitado con cookie `last_business_id`: landing del último negocio usado.
     * - Sin contexto (primera visita): landing genérica de la plataforma NovaSaaS.
     */
    public function index(Request $request): Response
    {
        $business = null;

        if ($request->user()) {
            $business = $request->user()->business;
        } elseif ($request->cookie('last_business_id')) {
            $business = Business::find($request->cookie('last_business_id'));
        }

        if (! $business) {
            return $this->platformLanding();
        }

        if ($business->type === 'barberia') {
            return $this->barbershopLanding($business);
        }

        return $this->storefrontLanding($business);
    }

    /**
     * Landing genérica de la plataforma NovaSaaS (primera visita).
     */
    private function platformLanding(): Response
    {
        return Inertia::render('WelcomePlatform', [
            'stats' => [
                'businesses' => Business::count(),
                'appointments' => Appointment::count(),
                'points' => (int) Customer::sum('points'),
            ],
        ]);
    }

    /**
     * Landing de barbería con agendamiento online.
     */
    private function barbershopLanding(Business $business): Response
    {
        $barbers = User::where('business_id', $business->id)->orderBy('name')->get(['id', 'name']);
        $services = Service::where('business_id', $business->id)
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'price', 'duration_minutes']);

        $availability = app(BookingAvailability::class);
        $professionalIds = $barbers->pluck('id')->all();

        // Días que aceptan reserva. Los cupos por profesional se piden
        // después, cuando el cliente elige a quién, para no traer de más.
        $timezone = $availability->timezoneFor($business);

        $days = collect($availability->bookableDays($business, $professionalIds))
            ->map(fn (CarbonInterface $day) => [
                'value' => $day->toDateString(),
                'label' => $day->translatedFormat('D d'),
                'long' => $day->translatedFormat('l d \d\e F'),
                'is_today' => $day->isToday(),
            ])
            ->values()
            ->all();

        return Inertia::render('Welcome', [
            'barbershop' => $business,
            'barbers' => $barbers,
            'services' => $services,
            'bookableDays' => $days,
            // El cliente necesita la zona para mostrar la hora como la
            // entiende el negocio, no como la del servidor.
            'timezone' => $timezone,
        ]);
    }

    /**
     * Cupos libres de un profesional para la fecha elegida.
     *
     * Responde JSON (no es una visita Inertia) porque el selector de
     * horarios lo consulta mientras el cliente navega el asistente de
     * reserva, sin recargar la página.
     */
    public function availability(Request $request, BookingAvailability $availability): JsonResponse
    {
        $validated = $request->validate([
            'business_id' => ['required', 'exists:businesses,id'],
            'user_id' => ['required', 'exists:users,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'service_id' => ['nullable', 'exists:services,id'],
        ]);

        $business = Business::findOrFail($validated['business_id']);

        // El profesional debe pertenecer al negocio: sin esto se podrían
        // leer los cupos de otro tenant por el id.
        $professionalBelongs = User::whereKey($validated['user_id'])
            ->where('business_id', $business->id)
            ->exists();

        abort_unless($professionalBelongs, 422, 'El profesional no pertenece a este negocio.');

        // El servicio también debe ser del negocio, por la misma razón.
        $service = null;

        if (! empty($validated['service_id'])) {
            $service = Service::where('business_id', $business->id)
                ->findOrFail($validated['service_id']);
        }

        $slots = $availability->slotsFor(
            $business,
            (int) $validated['user_id'],
            CarbonImmutable::parse($validated['date']),
            $service,
        );

        return response()->json([
            'slots' => $slots,
            'timezone' => $availability->timezoneFor($business),
        ]);
    }

    /**
     * Vitrina pública para tiendas y papelerías (catálogo destacado).
     */
    private function storefrontLanding(Business $business): Response
    {
        $products = Product::where('business_id', $business->id)
            ->where('stock', '>', 0)
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'description', 'price', 'stock']);

        return Inertia::render('WelcomeBusiness', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
                'type' => $business->type,
            ],
            'products' => $products,
        ]);
    }

    /**
     * Agendar cita desde la página pública para clientes sin necesidad de registro previo.
     */
    public function store(Request $request, BookingAvailability $availability): RedirectResponse
    {
        $validated = $request->validate([
            'business_id' => ['required', 'exists:businesses,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:20'],
            'user_id' => ['required', 'exists:users,id'],
            'service_id' => ['nullable', 'exists:services,id'],
            'start_time' => ['required', 'date', 'after:now'],
        ]);

        $business = Business::findOrFail($validated['business_id']);

        // El cliente, el profesional y el servicio deben pertenecer al
        // negocio del formulario. Sin esto se podría agendar en el
        // catálogo de otro tenant, ya que el id lo controla el cliente.
        $professionalBelongs = User::whereKey($validated['user_id'])
            ->where('business_id', $business->id)
            ->exists();

        if (! $professionalBelongs) {
            return back()
                ->withInput()
                ->withErrors(['user_id' => 'El profesional seleccionado no está disponible.']);
        }

        $service = null;
        $price = 0;

        if (! empty($validated['service_id'])) {
            $service = Service::where('business_id', $business->id)
                ->find($validated['service_id']);

            if (! $service) {
                return back()
                    ->withInput()
                    ->withErrors(['service_id' => 'El servicio seleccionado no está disponible.']);
            }

            $price = $service->price;
        }

        // El selector de horarios del cliente es una ayuda, no una
        // garantía: se revalida que el cupo siga libre en el servidor.
        $requestedStart = CarbonImmutable::parse($validated['start_time']);
        $slots = $availability->slotsFor($business, (int) $validated['user_id'], $requestedStart, $service);
        $stillAvailable = collect($slots)->contains(
            fn (array $slot) => CarbonImmutable::parse($slot['value'])->equalTo($requestedStart),
        );

        if (! $stillAvailable) {
            return back()
                ->withInput()
                ->withErrors(['start_time' => 'Ese horario acaba de ocuparse. Elige otro disponible.']);
        }

        // 1. Obtener o crear el cliente automáticamente por su número de teléfono
        $customer = Customer::firstOrCreate(
            [
                'business_id' => $business->id,
                'phone' => $validated['customer_phone'],
            ],
            [
                'name' => $validated['customer_name'],
                'points' => 0,
            ]
        );

        // 2. Crear la cita con el precio congelado del servicio elegido.
        $appointment = Appointment::create([
            'business_id' => $business->id,
            'customer_id' => $customer->id,
            'user_id' => $validated['user_id'],
            'service_id' => $service?->id,
            'price' => $price,
            'start_time' => $requestedStart,
            'status' => 'agendada',
            'client_approved' => true,
        ]);

        // 3. Emitir evento por WebSockets para pantalla física/TV (best-effort).
        try {
            broadcast(new TurnUpdated($validated['business_id'], $appointment->load('customer', 'user')));
        } catch (\Exception $e) {
            Log::warning('[PublicBooking] No se pudo emitir TurnUpdated (¿Reverb detenido?).', [
                'appointment_id' => $appointment->id,
                'business_id' => $appointment->business_id,
                'error' => $e->getMessage(),
            ]);
        }

        // 4. Disparar Webhook hacia n8n para programar recordatorios de 1 día, 1 hora y 10 minutos
        SendN8nWebhook::dispatch('appointment_created', [
            'appointment_id' => $appointment->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'start_time' => $appointment->start_time,
            'business_id' => $appointment->business_id,
        ]);

        return redirect()->back()->with('success', '¡Tu cita ha sido agendada con éxito! Te esperamos.');
    }
}
