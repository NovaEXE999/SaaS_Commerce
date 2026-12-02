@php
    /** @var \App\Models\Appointment $appointment */
    $cliente = $appointment->customer;
    $servicio = $appointment->service;
    $negocio = $appointment->business;
    $estados = [
        'agendada' => 'Agendada',
        'adelantada' => 'Adelantada',
        'reagendada' => 'Reagendada',
        'cancelada' => 'Cancelada',
        'completada' => 'Completada',
    ];
    $metodos = [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia bancaria',
        'tarjeta' => 'Tarjeta',
    ];
    $esCancelada = in_array($appointment->status, ['cancelada', 'reagendada'], true);
@endphp

@extends('invoices.print-layout')

@section('content')
<div class="invoice-sheet">
    <header class="invoice-head">
        <div>
            <p class="invoice-brand">{{ $negocio->name }}</p>
            <p class="invoice-muted">
                Comprobante de servicio<br>
                Emitido el {{ now()->format('d/m/Y') }}
            </p>
        </div>
        <div class="text-right">
            <p class="invoice-title">Factura de servicio</p>
            <p class="invoice-muted">
                N.º {{ str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT) }}<br>
                <span class="inline-block rounded-full bg-muted px-2 py-0.5 text-xs">
                    {{ $estados[$appointment->status] ?? $appointment->status }}
                </span>
            </p>
        </div>
    </header>

    <div class="invoice-parties">
        <div class="invoice-party">
            <p class="invoice-label">Cliente</p>
            <p class="font-medium">{{ $cliente?->name ?? '—' }}</p>
            @if ($cliente?->identification)
                <p class="invoice-muted">Identificación: {{ $cliente->identification }}</p>
            @endif
            @if ($cliente?->phone)
                <p class="invoice-muted">Teléfono / WhatsApp: {{ $cliente->phone }}</p>
            @endif
        </div>

        <div class="invoice-party">
            <p class="invoice-label">Profesional</p>
            <p class="font-medium">{{ $appointment->user?->name ?? '—' }}</p>
            <p class="invoice-muted">
                {{ $appointment->start_time->format('d/m/Y') }} a las
                {{ $appointment->start_time->format('H:i') }}
            </p>
            @if ($appointment->client_approved)
                <p class="invoice-muted">Adelanto aprobado por el cliente</p>
            @endif
        </div>
    </div>

    <table class="invoice-table">
        <thead>
            <tr>
                <th class="w-12">#</th>
                <th>Servicio</th>
                <th class="text-right">Duración</th>
                <th class="text-right">Precio</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-muted-foreground">1</td>
                <td>
                    {{ $servicio?->name ?? 'Servicio eliminado' }}
                    @if ($servicio?->description)
                        <p class="text-xs text-muted-foreground">
                            {{ $servicio->description }}
                        </p>
                    @endif
                </td>
                <td class="text-right tabular-nums">
                    {{ $servicio?->duration_minutes ? $servicio->duration_minutes.' min' : '30 min' }}
                </td>
                <td class="text-right tabular-nums font-medium">
                    $ {{ number_format((float) $appointment->price, 0) }}
                </td>
            </tr>
        </tbody>
    </table>

    <div class="invoice-totals">
        <div class="flex justify-between border-t border-foreground pt-3 text-lg font-semibold">
            <span>Total del servicio</span>
            <span class="tabular-nums">$ {{ number_format((float) $appointment->price, 0) }}</span>
        </div>
    </div>

    @if ($esCancelada)
        <div class="mt-6">
            <span class="inline-block rounded-md border border-border px-3 py-1 text-xs uppercase tracking-wider text-muted-foreground">
                {{ $appointment->status === 'cancelada' ? 'Servicio no prestado' : 'Servicio reprogramado' }}
            </span>
        </div>
    @endif

    @if ($appointment->justification)
        <div class="invoice-party mt-5">
            <p class="invoice-label">Justificación registrada en auditoría</p>
            {{ $appointment->justification }}
        </div>
    @endif

    <footer class="invoice-foot">
        <p>
            <strong>Condiciones:</strong> El precio corresponde al congelado al
            agendar la cita y no cambia aunque el catálogo se actualice después.
            @if ($appointment->status === 'completada')
                Servicio prestado: la venta quedó registrada y el cliente recibió
                sus puntos.
            @elseif ($esCancelada)
                Sin valor cobrado: la operación se conserva por trazabilidad pero
                no generó ingreso.
            @else
                Servicio pendiente: el cobro se registra al completar la cita.
            @endif
        </p>
    </footer>
</div>
@endsection