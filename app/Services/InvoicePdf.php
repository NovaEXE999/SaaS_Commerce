<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Sale;
use App\Support\AsciiSlug;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;

/**
 * Genera los PDF de comprobantes con dompdf.
 *
 * dompdf renderiza un motor propio, no un navegador: no ejecuta JavaScript y
 * su soporte de CSS moderno es parcial. Por eso las plantillas de
 * `resources/views/invoices/*-pdf.blade.php` usan tablas y clases propias en
 * lugar de las utilidades de Tailwind.
 */
class InvoicePdf
{
    /**
     * Factura de una venta de POS.
     */
    public function sale(Sale $sale): \Barryvdh\DomPDF\PDF
    {
        $sale->loadMissing(['business', 'customer', 'user', 'items.product', 'redemptions']);

        return $this->render('invoices.sale-pdf', [
            'sale' => $sale,
            'title' => 'Factura de venta '.$sale->id,
        ], $this->saleFilename($sale));
    }

    /**
     * Factura de un servicio de barbería o salón.
     */
    public function service(Appointment $appointment): \Barryvdh\DomPDF\PDF
    {
        $appointment->loadMissing(['business', 'customer', 'user', 'service']);

        return $this->render('invoices.service-pdf', [
            'appointment' => $appointment,
            'title' => 'Factura de servicio '.$appointment->id,
        ], $this->serviceFilename($appointment));
    }

    /**
     * Descarga el PDF de cualquier comprobante a partir de su modelo.
     */
    public function forModel(Model $model): \Barryvdh\DomPDF\PDF
    {
        return match (true) {
            $model instanceof Sale => $this->sale($model),
            $model instanceof Appointment => $this->service($model),
            default => throw new \InvalidArgumentException(
                'No hay comprobante PDF para el modelo '.$model::class.'.'
            ),
        };
    }

    /**
     * Nombre de archivo a partir de la ruta y el nombre de negocio.
     *
     * Se usa el nombre real del negocio en lugar del id para que el archivo
     * sea identificable al abrirlo en el explorador o compartirlo.
     */
    public function filenameFor(Model $model): string
    {
        return $model instanceof Sale
            ? $this->saleFilename($model)
            : $this->serviceFilename($model);
    }

    private function render(string $view, array $data, string $filename): \Barryvdh\DomPDF\PDF
    {
        // Orientación horizontal para la factura de venta: la tabla de
        // productos necesita el ancho y en vertical se parte en dos páginas
        // con muy pocos artículos.
        $pdf = Pdf::loadView($view, $data);

        $pdf->setPaper('a4', $view === 'invoices.sale-pdf' ? 'landscape' : 'portrait');

        return $pdf;
    }

    private function saleFilename(Sale $sale): string
    {
        $negocio = AsciiSlug::make($sale->business?->name ?? '');

        return "factura-venta-{$negocio}-".str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT).'.pdf';
    }

    private function serviceFilename(Appointment $appointment): string
    {
        $negocio = AsciiSlug::make($appointment->business?->name ?? '');

        return "factura-servicio-{$negocio}-".str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT).'.pdf';
    }
}
