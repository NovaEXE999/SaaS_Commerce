@php
    /** @var \App\Models\Appointment $appointment */
    $cliente = $appointment->customer;
    $servicio = $appointment->service;
    $negocio = $appointment->business;
    $metodos = [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia bancaria',
        'tarjeta' => 'Tarjeta',
    ];
    $estados = [
        'agendada' => 'Agendada',
        'adelantada' => 'Adelantada',
        'reagendada' => 'Reagendada',
        'cancelada' => 'Cancelada',
        'completada' => 'Completada',
    ];
    $esCancelada = in_array($appointment->status, ['cancelada', 'reagendada'], true);
@endphp

<table class="doc-head">
    <tr>
        <td>
            <div class="brand-name">{{ $negocio->name }}</div>
            <div class="muted small">
                Comprobante de servicio<br>
                Emitido el {{ now()->format('d/m/Y') }}
            </div>
        </td>
        <td class="right">
            <div class="doc-type">FACTURA DE SERVICIO</div>
            <div class="doc-number">
                N.º {{ str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT) }}<br>
                <span class="small">{{ $estados[$appointment->status] ?? $appointment->status }}</span>
            </div>
        </td>
    </tr>
</table>

<table class="parties">
    <tr>
        <td style="padding-right: 4mm">
            <div class="party-box">
                <div class="party-label">Cliente</div>
                <strong>{{ $cliente?->name ?? '—' }}</strong>
                @if ($cliente?->identification)
                    <div class="muted small">Identificación: {{ $cliente->identification }}</div>
                @endif
                @if ($cliente?->phone)
                    <div class="muted small">Teléfono / WhatsApp: {{ $cliente->phone }}</div>
                @endif
            </div>
        </td>
        <td style="padding-left: 4mm">
            <div class="party-box">
                <div class="party-label">Profesional</div>
                <strong>{{ $appointment->user?->name ?? '—' }}</strong>
                <div class="muted small">
                    {{ $appointment->start_time->format('d/m/Y') }} a las {{ $appointment->start_time->format('H:i') }}
                </div>
                @if ($appointment->client_approved)
                    <div class="muted small">Adelanto aprobado por el cliente</div>
                @endif
            </div>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
        <tr>
            <th style="width: 6%">#</th>
            <th>Servicio</th>
            <th class="num" style="width: 20%">Duración</th>
            <th class="num" style="width: 20%">Precio</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="muted">1</td>
            <td>
                {{ $servicio?->name ?? 'Servicio eliminado' }}
                @if ($servicio?->description)
                    <div class="muted small">{{ $servicio->description }}</div>
                @endif
            </td>
            <td class="num">
                {{ $servicio?->duration_minutes ? $servicio->duration_minutes.' min' : '30 min' }}
            </td>
            <td class="num">$ {{ number_format((float) $appointment->price, 0) }}</td>
        </tr>
    </tbody>
</table>

<table class="totals">
    <tr>
        <td class="grand">Total del servicio</td>
        <td class="grand grand-value">$ {{ number_format((float) $appointment->price, 0) }}</td>
    </tr>
</table>

{{-- Si la cita no se cobró, el documento lo dice con claridad en vez de
     presentar un total que el cliente nunca pagó. --}}
@if ($esCancelada)
    <div style="margin-top: 6mm">
        <span class="void-stamp">
            {{ $appointment->status === 'cancelada' ? 'Servicio no prestado' : 'Servicio reprogramado' }}
        </span>
    </div>
@endif

@if ($appointment->justification)
    <div style="margin-top: 5mm" class="party-box">
        <div class="party-label">Justificación registrada en auditoría</div>
        {{ $appointment->justification }}
    </div>
@endif

<div class="doc-foot">
    <strong>Condiciones:</strong> El precio de este comprobado corresponde al
    congelado al agendar la cita y no cambia aunque el catálogo se actualice
    después.

    @if ($appointment->status === 'completada')
        <br><strong>Servicio prestado.</strong> La venta asociada quedó registrada
        y el cliente recibió los puntos correspondientes a su fidelización.
    @elseif ($esCancelada)
        <br><strong>Sin valor cobrado.</strong> Esta operación se mantiene en el
        historial del negocio por trazabilidad, pero no generó ingreso.
    @else
        <br><strong>Servicio pendiente.</strong> La factura se emite como respaldo
        del acuerdo y el cobro se registra al completar la cita.
    @endif
</div>