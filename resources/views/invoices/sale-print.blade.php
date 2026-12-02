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

@extends('invoices.print-layout')

@section('content')
<div class="invoice-sheet">
    <header class="invoice-head">
        <div>
            <p class="invoice-brand">{{ $negocio->name }}</p>
            <p class="invoice-muted">
                Comprobante de venta<br>
                Emitido el {{ $sale->created_at->format('d/m/Y') }} a las
                {{ $sale->created_at->format('H:i') }}
            </p>
        </div>
        <div class="text-right">
            <p class="invoice-title">Factura de venta</p>
            <p class="invoice-muted">
                N.º {{ str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT) }}
            </p>
        </div>
    </header>

    <div class="invoice-parties">
        <div class="invoice-party">
            <p class="invoice-label">Cliente</p>
            <p class="font-medium">{{ $cliente?->name ?? 'Consumidor final' }}</p>
            @if ($cliente?->identification)
                <p class="invoice-muted">Identificación: {{ $cliente->identification }}</p>
            @endif
            @if ($cliente?->phone)
                <p class="invoice-muted">Teléfono: {{ $cliente->phone }}</p>
            @endif
            @if ($cliente && $cliente->points > 0)
                <p class="invoice-muted">Puntos acumulados: {{ $cliente->points }}</p>
            @endif
        </div>

        <div class="invoice-party">
            <p class="invoice-label">Atendido por</p>
            <p class="font-medium">{{ $sale->user?->name ?? '—' }}</p>
            <p class="invoice-muted">
                Forma de pago: {{ $metodos[$sale->payment_method] ?? $sale->payment_method }}
            </p>
            @if ($sale->payment_method === 'transferencia')
                <p class="invoice-muted">Comprobante de transferencia adjunto</p>
            @endif
        </div>
    </div>

    <table class="invoice-table">
        <thead>
            <tr>
                <th class="w-12">#</th>
                <th>Producto</th>
                <th class="text-right">Cantidad</th>
                <th class="text-right">Valor unitario</th>
                <th class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sale->items as $item)
                <tr>
                    <td class="text-muted-foreground">{{ $loop->iteration }}</td>
                    <td>
                        {{ $item->product?->name ?? 'Producto eliminado' }}
                        @if ($item->product?->description)
                            <p class="text-xs text-muted-foreground">
                                {{ $item->product->description }}
                            </p>
                        @endif
                    </td>
                    <td class="text-right tabular-nums">{{ $item->quantity }}</td>
                    <td class="text-right tabular-nums">
                        $ {{ number_format((float) $item->unit_price, 0) }}
                    </td>
                    <td class="text-right tabular-nums font-medium">
                        $ {{ number_format((float) $item->subtotal, 0) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="py-6 text-center text-muted-foreground">
                        Esta venta no tiene productos detallados.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="invoice-totals">
        <div class="flex justify-between py-1.5">
            <span class="text-muted-foreground">Subtotal</span>
            <span class="tabular-nums">$ {{ number_format($totalBruto, 0) }}</span>
        </div>
        @if ($descuento > 0)
            <div class="flex justify-between py-1.5">
                <span class="text-muted-foreground">
                    Descuento por puntos ({{ $redencion->points_redeemed }} pts)
                </span>
                <span class="tabular-nums">− $ {{ number_format($descuento, 0) }}</span>
            </div>
        @endif
        <div
            class="mt-1 flex justify-between border-t border-foreground pt-3 text-lg font-semibold"
        >
            <span>Total pagado</span>
            <span class="tabular-nums">$ {{ number_format((float) $sale->total_amount, 0) }}</span>
        </div>
    </div>

    <footer class="invoice-foot">
        <p>
            <strong>Condiciones:</strong> Documento generado automáticamente por
            NovaSaaS. Los valores se expresan en pesos colombianos (COP).
            @if ($descuento > 0)
                Se canjearon {{ $redencion->points_redeemed }} puntos por un
                descuento de $ {{ number_format($descuento, 0) }}.
            @endif
        </p>
    </footer>
</div>
@endsection