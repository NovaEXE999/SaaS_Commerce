<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoiceTitle ?? 'Comprobante' }} — NovaSaaS</title>
    <link rel="stylesheet" href="{{ asset('css/invoice.css') }}">
</head>
<body>
    {{-- Barra fuera del papel: disappear al imprimir. --}}
    <div class="invoice-toolbar">
        <div class="flex items-center gap-3">
            <a
                href="{{ $backUrl }}"
                class="inline-flex h-9 items-center rounded-full border border-[var(--line)] bg-white px-4 text-[13px] font-medium transition-colors hover:bg-[var(--surface)]"
            >
                ← Volver
            </a>
            <span class="text-[13px] text-[var(--ink-muted)]">
                Revisá el comprobante y usá «Imprimir» para guardarlo como PDF o mandarlo a la impresora.
            </span>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="button"
                onclick="window.print()"
                class="inline-flex h-9 items-center rounded-full bg-[var(--ink)] px-5 text-[13px] font-medium text-white transition-transform active:scale-95"
            >
                Imprimir
            </button>

            @isset($pdfUrl)
                <a
                    href="{{ $pdfUrl }}"
                    class="inline-flex h-9 items-center rounded-full border border-[var(--line)] bg-white px-5 text-[13px] font-medium transition-colors hover:bg-[var(--surface)]"
                >
                    Descargar PDF
                </a>
            @endisset
        </div>
    </div>

    @yield('content')
</body>
</html>