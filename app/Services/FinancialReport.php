<?php

namespace App\Services;

use App\Enums\ReportPeriod;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Customer;
use App\Models\PointRedemption;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Agrega las cifras del negocio para el reporte y sus exportaciones.
 *
 * Alcance deliberado: solo se agrega lo que hoy existe en la base. No hay
 * egresos, inversiones ni devoluciones registrados, así que el flujo de caja
 * se presenta como "solo ingresos" en lugar de inventar ceros que el usuario
 * leería como si fueran datos reales.
 */
class FinancialReport
{
    /**
     * Resuelve el rango a consultar a partir del periodo y la referencia.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function resolveRange(
        ReportPeriod $period,
        CarbonInterface $reference,
        string $timezone,
        ?CarbonInterface $customFrom = null,
        ?CarbonInterface $customTo = null,
    ): array {
        if ($period !== ReportPeriod::Personalizado) {
            return $period->range($reference, $timezone);
        }

        // Sin rango válido se cae al día de la referencia en vez de dejar
        // la consulta sin límites, que traería todo el histórico.
        if ($customFrom === null || $customTo === null) {
            return $period->range($reference, $timezone);
        }

        $desde = CarbonImmutable::instance($customFrom)->setTimezone($timezone)->startOfDay();
        $hasta = CarbonImmutable::instance($customTo)->setTimezone($timezone)->addDay()->startOfDay();

        // Rango invertido: se corrige en lugar de devolver [09:00, 09:00]
        // que SQLite y MySQL tratan de forma distinta.
        if ($hasta->lessThanOrEqualTo($desde)) {
            $hasta = $desde->addDay();
        }

        return [$desde, $hasta];
    }

    /**
     * Cifras de cabecera del reporte.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return array<string, mixed>
     */
    public function summarize(Business $business, array $range): array
    {
        [$desde, $hasta] = $range;

        $ventasQuery = $this->ventasQuery($business, $range);

        $ingresos = (float) (clone $ventasQuery)->sum('total_amount');
        $numeroVentas = (clone $ventasQuery)->count();
        $ticketPromedio = $numeroVentas > 0 ? round($ingresos / $numeroVentas, 2) : 0.0;

        // Ingresos separados por origen: caja vs servicios completados.
        $ingresosProductos = (float) (clone $ventasQuery)
            ->whereNull('appointment_id')
            ->sum('total_amount');

        $ingresosServicios = (float) (clone $ventasQuery)
            ->whereNotNull('appointment_id')
            ->sum('total_amount');

        $cantidadServicios = (clone $ventasQuery)->whereNotNull('appointment_id')->count();

        // Descuentos entregados: cada punto canjeado vale $1.000.
        $canjes = PointRedemption::where('business_id', $business->id)
            ->whereBetween('created_at', [$desde, $hasta])
            ->get(['points_redeemed', 'discount_amount']);

        $descuentos = (float) $canjes->sum('discount_amount');
        $puntosCanjeados = (int) $canjes->sum('points_redeemed');

        // Citas perdidas: valor no cobrado por cancelaciones y reagendamientos.
        $citasPerdidas = Appointment::where('business_id', $business->id)
            ->whereIn('status', ['cancelada', 'reagendada'])
            ->whereBetween('updated_at', [$desde, $hasta])
            ->get(['id', 'status', 'price', 'justification']);

        $cancelaciones = $citasPerdidas->where('status', 'cancelada')->count();
        $reagendamientos = $citasPerdidas->where('status', 'reagendada')->count();
        $valorNoCobrado = (float) $citasPerdidas->sum('price');

        // Fidelización: el saldo es acumulado, no del periodo, así que se
        // etiqueta aparte para no confundirlo con el resto.
        $puntosOtorgadosEnPeriodo = (int) Customer::where('business_id', $business->id)
            ->whereBetween('updated_at', [$desde, $hasta])
            ->sum('points');

        $auditorias = AuditLog::where('business_id', $business->id)
            ->whereBetween('created_at', [$desde, $hasta])
            ->count();

        // El neto es ingreso bruto menos lo ya descontado por canjes: los
        // canjes ya vienen restados del total de la venta, así que se suman
        // solo para mostrar el coste de la fidelización.
        $neto = round($ingresos, 2);

        return [
            'ingresos' => $ingresos,
            'ingresosProductos' => $ingresosProductos,
            'ingresosServicios' => $ingresosServicios,
            'cantidadVentas' => $numeroVentas,
            'cantidadServicios' => $cantidadServicios,
            'ticketPromedio' => $ticketPromedio,
            'descuentos' => $descuentos,
            'puntosCanjeados' => $puntosCanjeados,
            'cancelaciones' => $cancelaciones,
            'reagendamientos' => $reagendamientos,
            'valorNoCobrado' => $valorNoCobrado,
            'puntosOtorgados' => $puntosOtorgadosEnPeriodo,
            'auditorias' => $auditorias,
            'neto' => $neto,
            'ticketPromedioFormatted' => number_format($ticketPromedio, 0),
        ];
    }

    /**
     * Serie diaria para la gráfica del reporte.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return list<array{fecha: string, etiqueta: string, ingresos: float, ventas: int}>
     */
    public function dailySeries(Business $business, array $range): array
    {
        [$desde, $hasta] = $range;

        // Un rango de un año día a día son 365 iteraciones: se acota el
        // detalle a los últimos 90 días y se avisa en la interfaz.
        if ($desde->diffInDays($hasta) > 90) {
            $desde = $hasta->subDays(90);
        }

        $ventasPorDia = Sale::where('business_id', $business->id)
            ->whereBetween('created_at', [$desde, $hasta])
            ->get(['total_amount', 'created_at'])
            ->groupBy(fn (Sale $sale) => $sale->created_at->toDateString())
            ->map(fn ($group) => [
                'ingresos' => (float) $group->sum('total_amount'),
                'ventas' => $group->count(),
            ]);

        $serie = [];
        $cursor = $desde->copy();
        $limite = $hasta->copy();

        while ($cursor->lessThan($limite)) {
            $clave = $cursor->toDateString();
            $fila = $ventasPorDia->get($clave);

            $serie[] = [
                'fecha' => $clave,
                'etiqueta' => $cursor->translatedFormat('d/m'),
                'ingresos' => (float) ($fila['ingresos'] ?? 0),
                'ventas' => (int) ($fila['ventas'] ?? 0),
            ];

            $cursor = $cursor->addDay();
        }

        return $serie;
    }

    /**
     * Top de clientes por valor comprado en el rango.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return list<array{cliente: string, telefono: string|null, ventas: int, total: float}>
     */
    public function topCustomers(Business $business, array $range, int $limit = 8): array
    {
        return Sale::where('business_id', $business->id)
            ->whereBetween('created_at', [$range[0], $range[1]])
            ->whereNotNull('customer_id')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as ventas, SUM(total_amount) as total')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(function (Sale $fila) {
                $cliente = Customer::find($fila->customer_id);

                return [
                    'cliente' => $cliente?->name ?? 'Cliente eliminado',
                    'telefono' => $cliente?->phone,
                    'ventas' => (int) $fila->ventas,
                    'total' => (float) $fila->total,
                ];
            })
            ->all();
    }

    /**
     * Servicios más vendidos por facturación.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return list<array{servicio: string, citas: int, total: float}>
     */
    public function topServices(Business $business, array $range, int $limit = 8): array
    {
        return DB::table('sales')
            ->join('appointments', 'appointments.id', '=', 'sales.appointment_id')
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->where('sales.business_id', $business->id)
            ->where('appointments.business_id', $business->id)
            ->whereBetween('sales.created_at', [$range[0], $range[1]])
            ->groupBy('services.id', 'services.name')
            ->selectRaw('services.name as servicio, COUNT(sales.id) as citas, SUM(sales.total_amount) as total')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($fila) => [
                'servicio' => $fila->servicio,
                'citas' => (int) $fila->citas,
                'total' => (float) $fila->total,
            ])
            ->all();
    }

    /**
     * Ventas del rango, una fila por venta con su detalle.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     */
    public function salesRows(Business $business, array $range): Builder
    {
        // Los ítems y sus productos vienen eager porque el CSV de ventas
        // lista el detalle línea por línea: cargarlos bajo demanda
        // sería una consulta por venta.
        return Sale::with([
            'customer:id,name,identification',
            'user:id,name',
            'appointment:id,start_time',
            'items.product:id,name',
        ])
            ->where('business_id', $business->id)
            ->whereBetween('created_at', [$range[0], $range[1]])
            ->orderByDesc('created_at');
    }

    /**
     * Citas del rango con su estado, para el CSV de agenda.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     */
    public function appointmentRows(Business $business, array $range): Builder
    {
        return Appointment::with(['customer:id,name,phone', 'user:id,name', 'service:id,name,price'])
            ->where('business_id', $business->id)
            ->whereBetween('start_time', [$range[0], $range[1]])
            ->orderBy('start_time');
    }

    /**
     * Eventos de auditoría del rango.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     */
    public function auditRows(Business $business, array $range): Builder
    {
        return AuditLog::with('actor:id,name')
            ->where('business_id', $business->id)
            ->whereBetween('created_at', [$range[0], $range[1]])
            ->orderByDesc('created_at');
    }

    /**
     * Canjes de puntos del rango.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     */
    public function redemptionRows(Business $business, array $range): Builder
    {
        return PointRedemption::with('customer:id,name')
            ->where('business_id', $business->id)
            ->whereBetween('created_at', [$range[0], $range[1]])
            ->orderByDesc('created_at');
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     */
    private function ventasQuery(Business $business, array $range): Builder
    {
        return Sale::where('business_id', $business->id)
            ->whereBetween('created_at', [$range[0], $range[1]]);
    }
}
