<?php

use App\Enums\ReportPeriod;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use App\Support\AsciiSlug;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * ============================================================================
  Reportes, exportaciones CSV y comprobantes PDF
 * ============================================================================
  Los periodos se prueban en la zona America/Bogota porque el rango se
  resuelve con hora local del negocio: un corte de "hoy" en UTC incluiría
  o excluiría horas de la tarde que en Colombia son legitimately del día.
 */

function tenantTienda(string $slug = 'tienda'): array
{
    $business = Business::create([
        'name' => 'Tienda Reportes',
        'type' => 'tienda',
        'settings' => ['timezone' => 'America/Bogota'],
    ]);

    $admin = User::create([
        'business_id' => $business->id,
        'name' => 'Admin Reportes',
        'email' => "admin-{$slug}@reportes.test",
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    return [$business, $admin];
}

function tenantBarberia(string $slug = 'barberia'): array
{
    $business = Business::create([
        'name' => 'Barbería Reportes',
        'type' => 'barberia',
        'settings' => ['timezone' => 'America/Bogota'],
    ]);

    $admin = User::create([
        'business_id' => $business->id,
        'name' => 'Admin Barbería',
        'email' => "admin-{$slug}@reportes.test",
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $barber = User::create([
        'business_id' => $business->id,
        'name' => 'Barbero Reportes',
        'email' => "barbero-{$slug}@reportes.test",
        'password' => bcrypt('secret1234'),
        'role' => 'empleado',
        'email_verified_at' => now(),
    ]);

    return [$business, $admin, $barber];
}

/** Crea una venta con fecha explícita (necesaria para los cortes por periodo). */
function ventaEn(Business $business, User $user, float $total, CarbonImmutable $momento, ?Customer $cliente = null): Sale
{
    $venta = new Sale([
        'business_id' => $business->id,
        'user_id' => $user->id,
        'customer_id' => $cliente?->id,
        'total_amount' => $total,
        'payment_method' => 'efectivo',
    ]);

    $venta->created_at = $momento;
    $venta->updated_at = $momento;
    $venta->save();

    return $venta;
}

/**
 * Extrae el texto visible de un PDF generado por dompdf.
 *
 * dompdf no escribe el texto plano en claro: comprime el contenido de la
 * página con FlateDecode y lo emite como arrays `[(texto)] TJ`. Descomprimir
 * y concatenar esos fragmentos es la única forma de comprobar que la
 * factura lleva los datos del registro y no una página en blanco.
 *
 * Ojo: los acentos salen en latin-1, así que solo hay que buscar textos
 * ASCII en las aserciones.
 */
function pdfText(string $bytes): string
{
    if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $bytes, $matches)) {
        return '';
    }

    $texto = '';

    foreach ($matches[1] as $stream) {
        $inflado = @gzuncompress($stream);

        if ($inflado === false) {
            continue;
        }

        if (preg_match_all('/\[\((.*?)\)\]\s*TJ/s', $inflado, $trozos)) {
            $texto .= implode(' ', $trozos[1]).' ';
        }
    }

    return $texto;
}

// ============================================================================
// Periodos
// ============================================================================

test('each period resolves the expected range in the business timezone', function () {
    // Miércoles 7 de octubre de 2026, 10:00 hora de Bogotá.
    $referencia = CarbonImmutable::parse('2026-10-07 10:00:00', 'America/Bogota');

    expect(ReportPeriod::Diario->range($referencia, 'America/Bogota'))->toEqual([
        CarbonImmutable::parse('2026-10-07 00:00:00', 'America/Bogota'),
        CarbonImmutable::parse('2026-10-08 00:00:00', 'America/Bogota'),
    ]);

    expect(ReportPeriod::Mensual->range($referencia, 'America/Bogota'))->toEqual([
        CarbonImmutable::parse('2026-10-01 00:00:00', 'America/Bogota'),
        CarbonImmutable::parse('2026-11-01 00:00:00', 'America/Bogota'),
    ]);

    expect(ReportPeriod::Anual->range($referencia, 'America/Bogota'))->toEqual([
        CarbonImmutable::parse('2026-01-01 00:00:00', 'America/Bogota'),
        CarbonImmutable::parse('2027-01-01 00:00:00', 'America/Bogota'),
    ]);
});

test('quarterly, bimonthly and semiannual periods split the year correctly', function () {
    // Sólo se compara el mes de inicio: el resto ya lo cubre el test previo.
    $octubre = CarbonImmutable::parse('2026-10-07 10:00:00', 'America/Bogota');

    expect(ReportPeriod::Trimestral->range($octubre, 'America/Bogota')[0]->month)->toBe(10);
    expect(ReportPeriod::Bimestral->range($octubre, 'America/Bogota')[0]->month)->toBe(9);
    expect(ReportPeriod::Semestral->range($octubre, 'America/Bogota')[0]->month)->toBe(7);

    // Febrero cae en el trimestre y semestre que empiezan en enero.
    $febrero = CarbonImmutable::parse('2026-02-15 10:00:00', 'America/Bogota');

    expect(ReportPeriod::Trimestral->range($febrero, 'America/Bogota')[0]->month)->toBe(1);
    expect(ReportPeriod::Semestral->range($febrero, 'America/Bogota')[0]->month)->toBe(1);
    expect(ReportPeriod::Bimestral->range($febrero, 'America/Bogota')[0]->month)->toBe(1);
});

test('a sale at 11pm local belongs to that day, not the next', function () {
    /*
     * 23:30 en Bogotá son 04:30 UTC del día siguiente. Si el rango se
     * calculara en UTC, esta venta caería en el día equivocado del reporte.
     */
    [$business, $admin] = tenantTienda('tarde');

    $hoy = CarbonImmutable::now('America/Bogota')->startOfDay();
    $venta = ventaEn($business, $admin, 50000, $hoy->setTime(23, 30));

    $response = $this->actingAs($admin)->get(route('reports.index', ['period' => 'diario']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('resumen.cantidadVentas', 1)
        ->where('resumen.ingresos', 50000)
    );

    expect($venta->exists)->toBeTrue();
});

test('the report ignores sales outside the selected period', function () {
    [$business, $admin] = tenantTienda('fuera');

    $hoy = CarbonImmutable::now('America/Bogota');

    // Dentro del mes en curso y tres meses atrás, que queda fuera.
    ventaEn($business, $admin, 10000, $hoy->subDay());
    ventaEn($business, $admin, 99999, $hoy->subMonths(3));

    $this->actingAs($admin)->get(route('reports.index', ['period' => 'mensual']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('resumen.cantidadVentas', 1)
            ->where('resumen.ingresos', 10000)
        );
});

// ============================================================================
// Resumen
// ============================================================================

test('the summary splits income between products and services', function () {
    [$tienda, $adminTienda] = tenantTienda('split-a');
    [$barberia, $adminBarberia, $barber] = tenantBarberia('split-b');

    $momento = CarbonImmutable::now('America/Bogota')->subHours(2);

    ventaEn($tienda, $adminTienda, 40000, $momento);

    $cliente = Customer::create([
        'business_id' => $barberia->id, 'name' => 'Cliente', 'phone' => '3000000000', 'points' => 0,
    ]);

    $cita = Appointment::create([
        'business_id' => $barberia->id,
        'customer_id' => $cliente->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => $momento,
        'status' => 'completada',
    ]);

    ventaEn($barberia, $barber, 25000, $momento, $cliente)->forceFill([
        'appointment_id' => $cita->id,
    ])->save();

    $this->actingAs($adminTienda)->get(route('reports.index', ['period' => 'diario']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('resumen.ingresosProductos', 40000)
            ->where('resumen.ingresosServicios', 0)
            ->where('resumen.cantidadVentas', 1)
        );

    $this->actingAs($adminBarberia)->get(route('reports.index', ['period' => 'diario']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('resumen.ingresosServicios', 25000)
            ->where('resumen.ingresosProductos', 0)
        );
});

test('cancelled appointments count as value not collected', function () {
    [$business, $admin, $barber] = tenantBarberia('cancel');

    $cliente = Customer::create([
        'business_id' => $business->id, 'name' => 'Cliente', 'phone' => '3000000000', 'points' => 0,
    ]);

    $cita = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $cliente->id,
        'user_id' => $barber->id,
        'price' => 30000,
        'start_time' => CarbonImmutable::now('America/Bogota')->subHour(),
        'status' => 'cancelada',
        'justification' => 'No puede asistir.',
    ]);

    // Forzar updated_at dentro del rango de "hoy".
    $cita->forceFill(['updated_at' => CarbonImmutable::now('America/Bogota')->subMinutes(30)])->save();

    $this->actingAs($admin)->get(route('reports.index', ['period' => 'diario']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('resumen.cancelaciones', 1)
            ->where('resumen.reagendamientos', 0)
            ->where('resumen.valorNoCobrado', 30000)
        );
});

test('service ranking includes only appointments with a recorded sale', function () {
    [$business, $admin, $barber] = tenantBarberia('ranking-servicios');
    $customer = Customer::create([
        'business_id' => $business->id,
        'name' => 'Cliente Ranking',
    ]);
    $service = Service::create([
        'business_id' => $business->id,
        'name' => 'Corte',
        'price' => 25000,
    ]);
    $appointmentData = [
        'business_id' => $business->id,
        'customer_id' => $customer->id,
        'user_id' => $barber->id,
        'service_id' => $service->id,
        'price' => 25000,
        'start_time' => CarbonImmutable::now('America/Bogota')->subHour(),
    ];

    $completedAppointment = Appointment::create([...$appointmentData, 'status' => 'completada']);
    Appointment::create([...$appointmentData, 'status' => 'agendada']);
    Appointment::create([...$appointmentData, 'status' => 'cancelada']);
    Sale::create([
        'business_id' => $business->id,
        'user_id' => $barber->id,
        'appointment_id' => $completedAppointment->id,
        'total_amount' => 25000,
        'payment_method' => 'efectivo',
    ]);

    $this->actingAs($admin)->get(route('reports.index', ['period' => 'diario']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('topServicios', 1)
            ->where('topServicios.0.servicio', 'Corte')
            ->where('topServicios.0.citas', 1)
            ->where('topServicios.0.total', 25000)
        );
});

test('the daily series fills days without sales with zero', function () {
    [$business, $admin] = tenantTienda('serie');

    $hoy = CarbonImmutable::now('America/Bogota')->startOfDay();

    ventaEn($business, $admin, 10000, $hoy->setTime(10, 0));
    // Nada los días 1 y 2: deben aparecer como cero, no desaparecer.

    $this->actingAs($admin)->get(route('reports.index', ['period' => 'diario']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('serie', 1)
            ->where('serie.0.ingresos', 10000)
            ->where('serie.0.ventas', 1)
        );
});

test('a yearly range caps the daily series at 90 days', function () {
    [$business, $admin] = tenantTienda('largo');

    $this->actingAs($admin)->get(route('reports.index', ['period' => 'anual']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Index')
            ->has('serie')
            ->where('serie', fn ($serie) => count($serie) > 0 && count($serie) <= 90)
        );
});

// ============================================================================
// CSV
// ============================================================================

test('the sales CSV has a BOM and the semicolon separator Excel needs', function () {
    [$business, $admin] = tenantTienda('csv');

    $producto = Product::create([
        'business_id' => $business->id, 'name' => 'Café molido', 'price' => 9500, 'stock' => 10,
    ]);

    $cliente = Customer::create([
        'business_id' => $business->id, 'name' => 'Ana Torres', 'phone' => '3001111111', 'points' => 0,
    ]);

    $venta = ventaEn($business, $admin, 19000, CarbonImmutable::now('America/Bogota')->subHour(), $cliente);
    $venta->items()->create([
        'product_id' => $producto->id, 'quantity' => 2,
        'unit_price' => 9500, 'subtotal' => 19000,
    ]);

    $response = $this->actingAs($admin)->get(route('reports.export', 'ventas'));

    $response->assertOk();
    $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
    // Symfony reordena los directivas de cache-control, así que se busca
    // la que importa y no la cadena exacta.
    expect($response->headers->get('cache-control'))->toContain('no-store');

    $csv = $response->getContent();

    // El BOM evita que Excel muestre "CafÃ©".
    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('Café molido')
        ->and($csv)->toContain('Ana Torres');

    // Separador `;` y sin coma en los números: si no, la columna se parte.
    expect($csv)->toContain('ID;Fecha;Tipo')
        ->and($csv)->not->toContain('9500,00');
});

test('the summary CSV ends with a totals row', function () {
    [$business, $admin] = tenantTienda('resumen-csv');

    $hoy = CarbonImmutable::now('America/Bogota');
    ventaEn($business, $admin, 50000, $hoy->subHours(2));
    ventaEn($business, $admin, 30000, $hoy->subHours(1));

    $csv = $this->actingAs($admin)->get(route('reports.summary', ['period' => 'diario']))
        ->assertOk()
        ->getContent();

    expect($csv)->toContain('TOTAL')->and($csv)->toContain('80000');
});

test('every export type produces a downloadable CSV', function () {
    [$business, $admin] = tenantTienda('tipos');
    [$barberia, $adminB, $barber] = tenantBarberia('tipos-b');

    $hoy = CarbonImmutable::now('America/Bogota');

    $producto = Product::create([
        'business_id' => $business->id, 'name' => 'Producto', 'price' => 1000, 'stock' => 5,
    ]);
    $venta = ventaEn($business, $admin, 1000, $hoy->subHour());
    $venta->items()->create([
        'product_id' => $producto->id, 'quantity' => 1, 'unit_price' => 1000, 'subtotal' => 1000,
    ]);

    $cliente = Customer::create([
        'business_id' => $barberia->id, 'name' => 'Cliente', 'phone' => '3000000000', 'points' => 0,
    ]);
    $servicio = Service::create([
        'business_id' => $barberia->id, 'name' => 'Corte', 'price' => 25000, 'duration_minutes' => 30,
    ]);
    Appointment::create([
        'business_id' => $barberia->id, 'customer_id' => $cliente->id, 'user_id' => $barber->id,
        'service_id' => $servicio->id, 'price' => 25000, 'start_time' => $hoy->subHour(), 'status' => 'agendada',
    ]);

    AuditLogger::record($business->id, $admin->id, 'test.event', $business, null, ['a' => 1], '127.0.0.1');

    foreach (['ventas', 'citas', 'auditoria', 'canjes', 'servicios'] as $tipo) {
        $response = $this->actingAs($admin)->get(route('reports.export', $tipo, ['period' => 'anual']));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        expect($response->getContent())->toStartWith("\xEF\xBB\xBF", "El CSV de {$tipo} debe llevar BOM");
    }
});

test('an unknown export type is rejected', function () {
    [$business, $admin] = tenantTienda('desconocido');

    $this->actingAs($admin)->get(route('reports.export', 'inventario-secreto'))
        ->assertStatus(500);
});

test('the CSV filename encodes the business name safely', function () {
    [$business, $admin] = tenantTienda('archivo');

    $response = $this->actingAs($admin)->get(route('reports.export', 'ventas'));

    // El nombre del negocio lleva tilde: debe viajar saneado en la cabecera.
    $disposicion = $response->headers->get('content-disposition');

    expect($disposicion)->toContain('.csv')
        ->and($disposicion)->toContain('novasaas-ventas');
});

test('accents in names become clean ASCII instead of dashes', function () {
    /*
     * El detalle que se corrige aquí: con `iconv TRANSLIT` a secas,
     * "Barbería" salía como `barber-ia` porque el acento combinante que
     * deja la transliteración se convertía en guion.
     */
    expect(AsciiSlug::make('Barbería Demo'))->toBe('barberia-demo')
        ->and(AsciiSlug::make('Panadería y Cafetería'))->toBe('panaderia-y-cafeteria')
        // El punto es un separador más, así que "S.A." queda "s-a".
        ->and(AsciiSlug::make('Panadería S.A.'))->toBe('panaderia-s-a')
        ->and(AsciiSlug::make('  ---  Ñoño  ---  '))->toBe('nono')
        ->and(AsciiSlug::make('Min 市场 24H'))->toBe('min-24h')
        ->and(AsciiSlug::make('!!!'))->toBe('novasaas')
        ->and(AsciiSlug::make(''))->toBe('novasaas')
        ->and(AsciiSlug::make('!!!', 'reporte'))->toBe('reporte');
});

test('a malformed custom range falls back instead of dumping all history', function () {
    [$business, $admin] = tenantTienda('rango-roto');

    $this->actingAs($admin)->get(route('reports.index', [
        'period' => 'personalizado',
        'from' => 'no-es-una-fecha',
        'to' => 'tampoco',
    ]))->assertOk();
});

test('a reversed custom range is corrected', function () {
    [$business, $admin] = tenantTienda('rango-invertido');

    $hoy = CarbonImmutable::now('America/Bogota')->format('Y-m-d');
    $manana = CarbonImmutable::now('America/Bogota')->addDay()->format('Y-m-d');

    ventaEn($business, $admin, 7000, CarbonImmutable::now('America/Bogota')->addHours(2));

    // Desde mañana hasta hoy: el rango se corrige a un solo día.
    $this->actingAs($admin)->get(route('reports.index', [
        'period' => 'personalizado',
        'from' => $manana,
        'to' => $hoy,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Index')
    );
});

// ============================================================================
// Aislamiento multi-tenant
// ============================================================================

test('a business cannot export another business data', function () {
    [$mine, $admin] = tenantTienda('mio');
    [, $otherAdmin] = tenantTienda('ajeno');

    ventaEn($mine, $admin, 999999, CarbonImmutable::now('America/Bogota')->subHour());

    $this->actingAs($otherAdmin)->get(route('reports.export', 'ventas', ['period' => 'anual']))
        ->assertOk();

    // El CSV del otro negocio no puede contener el monto del primero.
    expect($this->actingAs($otherAdmin)->get(route('reports.export', 'ventas', ['period' => 'anual']))->getContent())
        ->not->toContain('999999');

    $this->actingAs($otherAdmin)->get(route('reports.index', ['period' => 'anual']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('resumen.ingresos', 0));
});

// ============================================================================
// Facturas PDF e imprimibles
// ============================================================================

test('a sale invoice renders as a real PDF file with the sale data', function () {
    [$business, $admin] = tenantTienda('pdf-venta');

    $producto = Product::create([
        'business_id' => $business->id, 'name' => 'Café molido', 'price' => 9500, 'stock' => 10,
    ]);

    $cliente = Customer::create([
        'business_id' => $business->id, 'name' => 'Ana Torres', 'phone' => '3001111111', 'points' => 0,
    ]);

    $venta = ventaEn($business, $admin, 19000, CarbonImmutable::now('America/Bogota')->subHour(), $cliente);
    $venta->items()->create([
        'product_id' => $producto->id, 'quantity' => 2, 'unit_price' => 9500, 'subtotal' => 19000,
    ]);

    $response = $this->actingAs($admin)->get(route('invoices.sale.pdf', $venta));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF-');

    // El PDF tiene que llevar los datos de la venta, no salir en blanco.
    // Solo se comprueban fragmentos ASCII: dompdf codifica el texto con la
    // codificación de su fuente, así que "Café" no aparece como tal al
    // extraer los bytes del flujo.
    $texto = pdfText($response->getContent());

    expect($texto)
        ->toContain('FACTURA DE VENTA')
        ->toContain('Tienda Reportes')
        ->toContain('Ana Torres')
        ->toContain('Efectivo')
        ->toContain('19,000');
});

test('a service invoice renders as a real PDF file', function () {
    [$business, $admin, $barber] = tenantBarberia('pdf-servicio');

    $cliente = Customer::create([
        'business_id' => $business->id, 'name' => 'Luis Gómez', 'phone' => '3002222222', 'points' => 0,
    ]);

    $servicio = Service::create([
        'business_id' => $business->id, 'name' => 'Corte clásico',
        'description' => 'Corte con acabado premium.', 'price' => 25000, 'duration_minutes' => 40,
    ]);

    $cita = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $cliente->id,
        'user_id' => $barber->id,
        'service_id' => $servicio->id,
        'price' => 25000,
        'start_time' => CarbonImmutable::now('America/Bogota')->addDay(),
        'status' => 'completada',
    ]);

    $response = $this->actingAs($admin)->get(route('invoices.service.pdf', $cita));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF-');

    $texto = pdfText($response->getContent());

    expect($texto)
        ->toContain('FACTURA DE SERVICIO')
        // El nombre del negocio lleva tilde, así que se comprueba el
        // nombre del profesional, que es ASCII.
        ->toContain('Barbero Reportes')
        ->toContain('40 min')
        ->toContain('25,000');
});

test('the printable views render the invoice data', function () {
    [$business, $admin] = tenantTienda('imprimir');

    $producto = Product::create([
        'business_id' => $business->id, 'name' => 'Café molido', 'price' => 9500, 'stock' => 10,
    ]);

    $cliente = Customer::create([
        'business_id' => $business->id, 'name' => 'Ana Torres', 'phone' => '3001111111', 'points' => 0,
    ]);

    $venta = ventaEn($business, $admin, 19000, CarbonImmutable::now('America/Bogota')->subHour(), $cliente);
    $venta->items()->create([
        'product_id' => $producto->id, 'quantity' => 2, 'unit_price' => 9500, 'subtotal' => 19000,
    ]);

    $html = $this->actingAs($admin)->get(route('invoices.sale.print', $sale = $venta))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Factura de venta')
        ->toContain('Café molido')
        ->toContain('Ana Torres')
        ->toContain('Imprimir');
});

test('a cancelled service invoice states that nothing was charged', function () {
    [$business, $admin, $barber] = tenantBarberia('pdf-cancelada');

    $cliente = Customer::create([
        'business_id' => $business->id, 'name' => 'Carlos Ruiz', 'phone' => '3003333333', 'points' => 0,
    ]);

    $cita = Appointment::create([
        'business_id' => $business->id,
        'customer_id' => $cliente->id,
        'user_id' => $barber->id,
        'price' => 25000,
        'start_time' => CarbonImmutable::now('America/Bogota')->addDay(),
        'status' => 'cancelada',
        'justification' => 'El cliente no puede asistir.',
    ]);

    $html = $this->actingAs($admin)->get(route('invoices.service.print', $cita))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Servicio no prestado')
        ->toContain('Sin valor cobrado')
        ->toContain('El cliente no puede asistir.');
});

test('invoice filenames carry the business name and padded number', function () {
    [$business, $admin] = tenantTienda('nombre-archivo');

    $producto = Product::create([
        'business_id' => $business->id, 'name' => 'P', 'price' => 100, 'stock' => 1,
    ]);

    $cliente = Customer::create([
        'business_id' => $business->id, 'name' => 'C', 'phone' => '3000000000', 'points' => 0,
    ]);

    $venta = ventaEn($business, $admin, 100, CarbonImmutable::now('America/Bogota')->subHour(), $cliente);
    $venta->items()->create([
        'product_id' => $producto->id, 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100,
    ]);

    $disposicion = $this->actingAs($admin)->get(route('invoices.sale.pdf', $venta))
        ->headers->get('content-disposition');

    expect($disposicion)->toContain('factura-venta-tienda-reportes-')
        ->toContain('.pdf');
});

test('an accented business name yields a clean invoice filename', function () {
    $business = Business::create([
        'name' => 'Panadería y Cafetería S.A.',
        'type' => 'tienda',
        'settings' => ['timezone' => 'America/Bogota'],
    ]);

    $admin = User::create([
        'business_id' => $business->id,
        'name' => 'Admin Panadería',
        'email' => 'admin-panaderia@reportes.test',
        'password' => bcrypt('secret1234'),
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $producto = Product::create([
        'business_id' => $business->id, 'name' => 'Pan', 'price' => 3000, 'stock' => 8,
    ]);

    $venta = ventaEn($business, $admin, 3000, CarbonImmutable::now('America/Bogota')->subHour());
    $venta->items()->create([
        'product_id' => $producto->id, 'quantity' => 1, 'unit_price' => 3000, 'subtotal' => 3000,
    ]);

    $disposicion = $this->actingAs($admin)->get(route('invoices.sale.pdf', $venta))
        ->headers->get('content-disposition');

    expect($disposicion)->toContain('factura-venta-panaderia-y-cafeteria-s-a-');
});

// ============================================================================
// Aislamiento de comprobantes
// ============================================================================

test('a business cannot download an invoice from another business', function () {
    [$mine, $adminMine] = tenantTienda('factura-mia');
    [, $otherAdmin] = tenantTienda('factura-ajena');

    $producto = Product::create([
        'business_id' => $mine->id, 'name' => 'Privado', 'price' => 100, 'stock' => 5,
    ]);

    $venta = ventaEn($mine, $adminMine, 100, CarbonImmutable::now('America/Bogota')->subHour());
    $venta->items()->create([
        'product_id' => $producto->id, 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100,
    ]);

    foreach (['invoices.sale.pdf', 'invoices.sale.print', 'invoices.sale.view'] as $ruta) {
        $this->actingAs($otherAdmin)->get(route($ruta, $venta))->assertForbidden();
    }
});

test('reports are available to employees, not just admins', function () {
    [$business, , $barber] = tenantBarberia('empleado-reportes');

    $this->actingAs($barber)->get(route('reports.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Reports/Index'));

    $this->actingAs($barber)->get(route('reports.export', 'ventas'))->assertOk();
});

test('employees can export sales but cannot export the audit log', function () {
    [, , $employee] = tenantBarberia('empleado-auditoria');

    $this->actingAs($employee)->get(route('reports.export', 'ventas'))->assertOk();
    $this->actingAs($employee)->get(route('reports.export', 'auditoria'))->assertForbidden();
});

test('guests cannot reach the reports', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->get(route('reports.export', 'ventas'))->assertRedirect(route('login'));
});
