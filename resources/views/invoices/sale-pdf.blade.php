@php
    /** @var \App\Models\Sale $sale */
    $cliente = $sale->customer;
    $negocio = $sale->business;
    $redencion = $sale->redemptions->first();
    $descuento = (float) ($redencion?->discount_amount ?? 0);
    $totalBruto = (float) $sale->total_amount + $descuento;
    $metodos = [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia bancaria',
        'tarjeta' => 'Tarjeta',
    ];
@endphp

<table class="doc-head">
    <tr>
        <td>
            <div class="brand-name">{{ $negocio->name }}</div>
            <div class="muted small">
                Comprobante de venta<br>
                Emitido el {{ $sale->created_at->format('d/m/Y') }} a las {{ $sale->created_at->format('H:i') }}
            </div>
        </td>
        <td class="right">
            <div class="doc-type">FACTURA DE VENTA</div>
            <div class="doc-number">N.º {{ str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT) }}</div>
        </td>
    </tr>
</table>

<table class="parties">
    <tr>
        <td style="padding-right: 4mm">
            <div class="party-box">
                <div class="party-label">Cliente</div>
                <strong>{{ $cliente?->name ?? 'Consumidor final' }}</strong>
                @if ($cliente?->identification)
                    <div class="muted small">Identificación: {{ $cliente->identification }}</div>
                @endif
                @if ($cliente?->phone)
                    <div class="muted small">Teléfono: {{ $cliente->phone }}</div>
                @endif
                @if ($cliente && $cliente->points > 0)
                    <div class="muted small">Puntos acumulados: {{ $cliente->points }}</div>
                @endif
            </div>
        </td>
        <td style="padding-left: 4mm">
            <div class="party-box">
                <div class="party-label">Atendido por</div>
                <strong>{{ $sale->user?->name ?? '—' }}</strong>
                <div class="muted small">Forma de pago: {{ $metodos[$sale->payment_method] ?? $sale->payment_method }}</div>
                @if ($sale->payment_method === 'transferencia')
                    <div class="muted small">Comprobante de transferencia adjunto</div>
                @endif
            </div>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
        <tr>
            <th style="width: 6%">#</th>
            <th>Producto</th>
            <th class="num" style="width: 12%">Cantidad</th>
            <th class="num" style="width: 18%">Valor unitario</th>
            <th class="num" style="width: 20%">Subtotal</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($sale->items as $item)
            <tr>
                <td class="muted">{{ $loop->iteration }}</td>
                <td>
                    {{ $item->product?->name ?? 'Producto eliminado' }}
                    @if ($item->product?->description)
                        <div class="muted small">{{ $item->product->description }}</div>
                    @endif
                </td>
                <td class="num">{{ $item->quantity }}</td>
                <td class="num">$ {{ number_format((float) $item->unit_price, 0) }}</td>
                <td class="num">$ {{ number_format((float) $item->subtotal, 0) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="center muted">Esta venta no tiene productos detallados.</td>
            </tr>
        @endforelse
    </tbody>
</table>

<table class="totals">
    <tr>
        <td class="label">Subtotal</td>
        <td class="grand-value">$ {{ number_format($totalBruto, 0) }}</td>
    </tr>
    @if ($descuento > 0)
        <tr>
            <td class="label">Descuento por puntos ({{ $redencion->points_redeemed }} pts)</td>
            <td class="grand-value">− $ {{ number_format($descuento, 0) }}</td>
        </tr>
    @endif
    <tr>
        <td class="grand">Total pagado</td>
        <td class="grand grand-value">$ {{ number_format((float) $sale->total_amount, 0) }}</td>
    </tr>
</table>

<div class="doc-foot">
    <strong>Condiciones:</strong> Documento generado automáticamente por NovaSaaS.
    Los valores se expresan en pesos colombianos (COP). Esta factura refleja una
    operación ya registrada en el sistema y no altera el inventario ni el saldo
    del cliente por sí sola.

    @if ($descuento > 0)
        <br><strong>Fidelización:</strong> se canjearon {{ $redencion->points_redeemed }} puntos
        por un descuento de $ {{ number_format($descuento, 0) }}.
    @endif
</div>