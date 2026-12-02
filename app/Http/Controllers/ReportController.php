<?php

namespace App\Http\Controllers;

use App\Enums\ReportPeriod;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\Sale;
use App\Services\BookingAvailability;
use App\Services\CsvWriter;
use App\Services\FinancialReport;
use App\Services\InvoicePdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Reportes financieros, exportaciones CSV y comprobantes PDF.
 *
 * Todo se acota al negocio del usuario: el filtro `business_id` está en la
 * consulta base de cada método y nunca se recibe desde el request.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly FinancialReport $report,
        private readonly CsvWriter $csv,
        private readonly InvoicePdf $pdf,
        private readonly BookingAvailability $availability,
    ) {}

    /**
     * Pantalla de reportes con las cifras del periodo elegido.
     */
    public function index(Request $request): InertiaResponse
    {
        $business = $request->user()->business;
        $timezone = $this->availability->timezoneFor($business);

        $period = $this->resolvePeriod($request);
        $range = $this->report->resolveRange(
            $period,
            now($timezone),
            $timezone,
            $this->parseDate($request->input('from')),
            $this->parseDate($request->input('to')),
        );

        $ventas = $this->report->salesRows($business, $range)
            ->limit(50)
            ->get()
            ->map(fn (Sale $sale) => [
                'id' => $sale->id,
                'fecha' => $sale->created_at->format('d/m/Y H:i'),
                'tipo' => $sale->appointment_id ? 'Servicio' : 'Venta',
                'cliente' => $sale->customer?->name ?? 'Consumidor final',
                'metodo' => $sale->payment_method,
                'total' => (float) $sale->total_amount,
                'tiene_pdf' => true,
            ]);

        $citas = $this->report->appointmentRows($business, $range)
            ->limit(50)
            ->get()
            ->map(fn (Appointment $cita) => [
                'id' => $cita->id,
                'inicio' => $cita->start_time->format('d/m/Y H:i'),
                'cliente' => $cita->customer?->name ?? '—',
                'servicio' => $cita->service?->name ?? '—',
                'estado' => $cita->status,
                'precio' => (float) $cita->price,
                'tiene_pdf' => true,
            ]);

        return Inertia::render('Reports/Index', [
            'period' => $period->value,
            'periodosDisponibles' => collect(ReportPeriod::selectors())
                ->map(fn (ReportPeriod $p) => [
                    'value' => $p->value,
                    'label' => $p->label(),
                    'labelRango' => $p->labelWithRange(now($timezone), $timezone),
                ])
                ->values()
                ->all(),
            'rango' => [
                'desde' => $range[0]->format('Y-m-d'),
                'hasta' => $range[1]->subDay()->format('Y-m-d'),
                'etiqueta' => $period->labelWithRange(now($timezone), $timezone),
            ],
            'timezone' => $timezone,
            'resumen' => $this->report->summarize($business, $range),
            'serie' => $this->report->dailySeries($business, $range),
            'topClientes' => $this->report->topCustomers($business, $range),
            'topServicios' => $this->report->topServices($business, $range),
            'ventas' => $ventas,
            'citas' => $citas,
            // La plataforma aún no registra egresos ni inversiones: se declara
            // en la interfaz para que la ausencia de datos no se lea como un
            // balance en cero.
            'categoriasPendientes' => ['Egresos', 'Inversiones', 'Devoluciones'],
        ]);
    }

    /**
     * Exporta un conjunto de datos a CSV según el periodo.
     */
    public function exportCsv(Request $request, string $tipo): Response
    {
        if ($tipo === 'auditoria') {
            abort_unless($request->user()->role === 'admin', 403);
        }

        $business = $request->user()->business;
        $timezone = $this->availability->timezoneFor($business);

        $period = $this->resolvePeriod($request);
        $range = $this->report->resolveRange(
            $period,
            now($timezone),
            $timezone,
            $this->parseDate($request->input('from')),
            $this->parseDate($request->input('to')),
        );

        [$encabezados, $filas, $nombre] = $this->buildDataset($tipo, $business, $range, $period, $timezone);

        $contenido = $this->csv->build($encabezados, $filas);
        $archivo = $this->csv->filename("novasaas-{$nombre}-{$period->slug(now($timezone), $timezone)}");

        return response($contenido, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$archivo.'"',
            'Content-Length' => (string) strlen($contenido),
            // Evita que una respuesta antigua sobreviva en caché del proxy.
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Exporta el reporte de un periodo completo a CSV, una fila por día.
     */
    public function exportSummaryCsv(Request $request): Response
    {
        $business = $request->user()->business;
        $timezone = $this->availability->timezoneFor($business);

        $period = $this->resolvePeriod($request);
        $range = $this->report->resolveRange(
            $period,
            now($timezone),
            $timezone,
            $this->parseDate($request->input('from')),
            $this->parseDate($request->input('to')),
        );

        $resumen = $this->report->summarize($business, $range);
        $serie = $this->report->dailySeries($business, $range);

        $filas = array_map(fn (array $dia) => [
            $dia['fecha'],
            $dia['etiqueta'],
            $dia['ventas'],
            $dia['ingresos'],
        ], $serie);

        // Totales al final: con Excel se puede leer el resumen sin recalcular.
        $filas[] = ['', 'TOTAL', array_sum(array_column($filas, 2)), array_sum(array_column($filas, 3))];

        $contenido = $this->csv->build(
            ['Fecha', 'Día', 'Ventas', 'Ingresos'],
            $filas,
        );

        $archivo = $this->csv->filename("novasaas-resumen-{$period->slug(now($timezone), $timezone)}");

        return response($contenido, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$archivo.'"',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Vista imprimible de la factura de venta en el navegador.
     *
     * El diseño usa las utilidades de la app, así que se ve idéntico a la
     * pantalla; el PDF es la variante con el motor de dompdf.
     */
    public function salePrint(Request $request, Sale $sale)
    {
        $this->authorizeSameBusiness($request, $sale);

        $sale->loadMissing(['business', 'customer', 'user', 'items.product', 'redemptions']);

        return view('invoices.sale-print', [
            'sale' => $sale,
            'invoiceTitle' => 'Factura de venta '.$sale->id,
            'backUrl' => route('reports.index'),
            'pdfUrl' => route('invoices.sale.pdf', $sale),
        ]);
    }

    /**
     * Vista imprimible de la factura de servicio.
     */
    public function servicePrint(Request $request, Appointment $appointment)
    {
        $this->authorizeSameBusiness($request, $appointment);

        $appointment->loadMissing(['business', 'customer', 'user', 'service']);

        return view('invoices.service-print', [
            'appointment' => $appointment,
            'invoiceTitle' => 'Factura de servicio '.$appointment->id,
            'backUrl' => route('reports.index'),
            'pdfUrl' => route('invoices.service.pdf', $appointment),
        ]);
    }

    /**
     * Descarga el PDF de una factura de venta.
     */
    public function salePdf(Request $request, Sale $sale)
    {
        $this->authorizeSameBusiness($request, $sale);

        return $this->pdf->sale($sale)->download($this->pdf->filenameFor($sale));
    }

    /**
     * Muestra el PDF en el navegador en vez de descargarlo.
     */
    public function salePdfInline(Request $request, Sale $sale)
    {
        $this->authorizeSameBusiness($request, $sale);

        return $this->pdf->sale($sale)->stream($this->pdf->filenameFor($sale));
    }

    /**
     * Descarga el PDF de una factura de servicio.
     */
    public function servicePdf(Request $request, Appointment $appointment)
    {
        $this->authorizeSameBusiness($request, $appointment);

        return $this->pdf->service($appointment)->download($this->pdf->filenameFor($appointment));
    }

    /**
     * Muestra el PDF de servicio en el navegador.
     */
    public function servicePdfInline(Request $request, Appointment $appointment)
    {
        $this->authorizeSameBusiness($request, $appointment);

        return $this->pdf->service($appointment)->stream($this->pdf->filenameFor($appointment));
    }

    /**
     * Construye encabezados y filas del conjunto pedido.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return array{0: list<string>, 1: list<list<mixed>>, 2: string}
     */
    private function buildDataset(
        string $tipo,
        Business $business,
        array $range,
        ReportPeriod $period,
        string $timezone,
    ): array {
        return match ($tipo) {
            'ventas' => [
                [
                    'ID', 'Fecha', 'Tipo', 'Cliente', 'Identificación', 'Teléfono',
                    'Método de pago', 'Items', 'Productos', 'Subtotal',
                    'Descuento puntos', 'Total', 'Usuario',
                ],
                $this->report->salesRows($business, $range)->get()->map(fn (Sale $v) => [
                    $v->id,
                    $v->created_at->format('d/m/Y H:i:s'),
                    $v->appointment_id ? 'Servicio' : 'Venta de producto',
                    $v->customer?->name ?? 'Consumidor final',
                    $v->customer?->identification,
                    $v->customer?->phone,
                    $v->payment_method,
                    $v->items->count(),
                    // El detalle en una sola celda: el CSV sigue siendo
                    // una fila por venta, que es lo que permite sumar.
                    $v->items->map(
                        fn ($item) => $item->quantity.'x '.($item->product?->name ?? 'Producto eliminado')
                    )->implode(' | '),
                    (float) $v->items->sum('subtotal'),
                    (float) $v->redemptions->sum('discount_amount'),
                    (float) $v->total_amount,
                    $v->user?->name,
                ])->all(),
                'ventas',
            ],

            'citas' => [
                [
                    'ID', 'Fecha y hora', 'Cliente', 'Teléfono', 'Servicio',
                    'Profesional', 'Precio', 'Estado', 'Justificación', 'Aprobada por cliente',
                ],
                $this->report->appointmentRows($business, $range)->get()->map(fn (Appointment $c) => [
                    $c->id,
                    $c->start_time->format('d/m/Y H:i:s'),
                    $c->customer?->name ?? '—',
                    $c->customer?->phone,
                    $c->service?->name ?? '—',
                    $c->user?->name ?? '—',
                    (float) $c->price,
                    $c->status,
                    $c->justification,
                    $c->client_approved ? 'Sí' : 'No',
                ])->all(),
                'citas',
            ],

            'auditoria' => [
                [
                    'ID', 'Fecha', 'Acción', 'Actor', 'Registro', 'ID registro',
                    'Valor anterior', 'Valor nuevo', 'IP',
                ],
                $this->report->auditRows($business, $range)->get()->map(fn ($log) => [
                    $log->id,
                    $log->created_at->format('d/m/Y H:i:s'),
                    $log->action,
                    $log->actor?->name ?? 'Sistema',
                    class_basename((string) $log->auditable_type),
                    $log->auditable_id,
                    $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : '',
                    $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : '',
                    $log->ip,
                ])->all(),
                'auditoria',
            ],

            'canjes' => [
                ['ID', 'Fecha', 'Cliente', 'Puntos canjeados', 'Descuento', 'Descripción'],
                $this->report->redemptionRows($business, $range)->get()->map(fn ($c) => [
                    $c->id,
                    $c->created_at->format('d/m/Y H:i:s'),
                    $c->customer?->name ?? '—',
                    $c->points_redeemed,
                    (float) $c->discount_amount,
                    $c->description,
                ])->all(),
                'canjes-puntos',
            ],

            'servicios' => [
                ['Servicio', 'Citas', 'Facturado'],
                array_map(
                    fn (array $s) => [$s['servicio'], $s['citas'], $s['total']],
                    $this->report->topServices($business, $range, 200),
                ),
                'servicios',
            ],

            default => throw new \InvalidArgumentException("Tipo de exportación desconocido: {$tipo}"),
        };
    }

    /**
     * Lee el periodo de la request con fallback a mensual.
     */
    private function resolvePeriod(Request $request): ReportPeriod
    {
        $valor = $request->input('period', ReportPeriod::Mensual->value);

        return ReportPeriod::tryFrom((string) $valor) ?? ReportPeriod::Mensual;
    }

    private function parseDate(?string $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Exception) {
            // Una fecha corrupta no debe tumbar la exportación: se ignora y
            // el rango cae al periodo preseleccionado.
            return null;
        }
    }

    /**
     * Corta el acceso a registros de otro negocio.
     */
    private function authorizeSameBusiness(Request $request, Sale|Appointment $model): void
    {
        abort_unless(
            $model->business_id === $request->user()->business_id,
            403,
            'Este registro pertenece a otro negocio.'
        );
    }
}
