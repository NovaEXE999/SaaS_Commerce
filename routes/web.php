<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\FinancialMovementController;
use App\Http\Controllers\PointRedemptionController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\ServiceController;
use App\Http\Middleware\RememberLastBusiness;

// Página pública de presentación y agendamiento online
Route::get('/', [PublicBookingController::class, 'index'])->name('home');
Route::post('public-booking', [PublicBookingController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('public-booking.store');

// Cupos libres del asistente de reserva. Responde JSON porque lo consulta
// el selector de horarios mientras el cliente navega, sin recargar.
Route::get('public-availability', [PublicBookingController::class, 'availability'])
    ->middleware('throttle:60,1')
    ->name('public-availability');

Route::middleware(['auth', 'verified', RememberLastBusiness::class])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Módulo Tienda/Inventario
    Route::resource('products', ProductController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('sales', SaleController::class)->only(['index', 'create', 'store']);
    Route::post('sales/{sale}/refund', [SaleController::class, 'refund'])->name('sales.refund');

    // Módulo Clientes (Administradores y Empleados)
    Route::get('customers/search', [CustomerController::class, 'search'])
        ->middleware('throttle:60,1')
        ->name('customers.search');
    Route::resource('customers', CustomerController::class)->only(['index', 'store', 'update', 'destroy']);

    // Módulo Fidelización: canje manual de puntos por descuento futuro
    Route::post('point-redemptions', [PointRedemptionController::class, 'store'])->name('point-redemptions.store');

    // Libro mayor: los administradores registran y consultan los egresos.
    Route::get('financial-movements', [FinancialMovementController::class, 'index'])->name('financial-movements.index');
    Route::post('financial-movements', [FinancialMovementController::class, 'store'])->name('financial-movements.store');

    Route::get('cash-registers', [CashRegisterController::class, 'index'])->name('cash-registers.index');
    Route::post('cash-registers', [CashRegisterController::class, 'open'])->name('cash-registers.open');
    Route::post('cash-registers/{cashRegister}/close', [CashRegisterController::class, 'close'])->name('cash-registers.close');

    // Módulo Barbería (Citas y Turnero)
    Route::resource('appointments', AppointmentController::class)->only(['index', 'store']);
    Route::put('appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])->name('appointments.status');
    Route::get('turnero', [AppointmentController::class, 'turnScreen'])->name('turnero');

    // Catálogo de Servicios con precio (Administradores y Empleados)
    Route::resource('services', ServiceController::class)->only(['index', 'store', 'update', 'destroy']);

    // Módulo Gestión de Personal / Empleados (Solo Administrador)
    Route::resource('employees', EmployeeController::class)->only(['index', 'store', 'destroy']);
    Route::put('employees/{employee}/restore', [EmployeeController::class, 'restore'])->name('employees.restore');

    // Módulo Auditoría Global (Solo Administrador)
    Route::get('audit', [AuditController::class, 'index'])->name('audit.index');

    /*
     * Reportes, exportaciones CSV y comprobantes PDF.

     * Las descargas llevan throttle propio porque generar un PDF es mucho
     * más caro que servir una página: sin límite, un usuario que pulse el
     * botón en bucle satura la cola de Reverb y el servidor.
     */
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/summary.csv', [ReportController::class, 'exportSummaryCsv'])->name('reports.summary');
    Route::get('reports/{tipo}.csv', [ReportController::class, 'exportCsv'])->name('reports.export');

    Route::middleware('throttle:20,1')->group(function () {
        Route::get('invoices/sale/{sale}/print', [ReportController::class, 'salePrint'])->name('invoices.sale.print');
        Route::get('invoices/service/{appointment}/print', [ReportController::class, 'servicePrint'])->name('invoices.service.print');
        Route::get('invoices/sale/{sale}/pdf', [ReportController::class, 'salePdf'])->name('invoices.sale.pdf');
        Route::get('invoices/sale/{sale}/view', [ReportController::class, 'salePdfInline'])->name('invoices.sale.view');
        Route::get('invoices/service/{appointment}/pdf', [ReportController::class, 'servicePdf'])->name('invoices.service.pdf');
        Route::get('invoices/service/{appointment}/view', [ReportController::class, 'servicePdfInline'])->name('invoices.service.view');
    });
});

require __DIR__.'/settings.php';
