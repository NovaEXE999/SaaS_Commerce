<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'Comprobante')</title>

    <style>
        /*
          Hoja de estilos compartida por el PDF y la vista imprimible.

          dompdf no soporta flexbox ni grid, así que el layout se construye
          con tablas y con display:block/inline-block. Esta restricción no
          aplica a la vista web (ver resources/css/invoice.css), que sí usa
          Tailwind; por eso son dos hojas y no una.
        */
        @page {
            margin: 18mm 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10.5px;
            line-height: 1.45;
            color: #1C1C1E;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .muted { color: #6E6E73; }
        .small { font-size: 9px; }
        .right { text-align: right; }
        .center { text-align: center; }

        /* Cabecera del documento */
        .doc-head { margin-bottom: 14mm; }

        .doc-head td { vertical-align: top; }

        .brand-name {
            font-size: 15px;
            font-weight: bold;
            letter-spacing: -0.3px;
        }

        .doc-type {
            font-size: 20px;
            font-weight: bold;
            text-align: right;
            letter-spacing: -0.5px;
        }

        .doc-number {
            text-align: right;
            font-size: 11px;
            color: #6E6E73;
        }

        /* Bloque de datos del emisor y del cliente */
        .parties td { vertical-align: top; width: 50%; }

        .party-box {
            background-color: #F5F5F7;
            border: 1px solid #E2E2E6;
            border-radius: 3px;
            padding: 7px 9px;
        }

        .party-label {
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: #6E6E73;
            margin-bottom: 3px;
        }

        /* Tabla de líneas */
        .items { margin-top: 8mm; }

        .items th {
            background-color: #F2F2F7;
            border-bottom: 1px solid #D1D1D6;
            padding: 6px 7px;
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #3A3A3C;
            text-align: left;
        }

        .items td {
            border-bottom: 1px solid #EBEBF0;
            padding: 6px 7px;
            vertical-align: top;
        }

        .items .num { text-align: right; white-space: nowrap; }

        /* Totales */
        .totals {
            width: 45%;
            margin-left: auto;
            margin-top: 6mm;
        }

        .totals td { padding: 4px 7px; }

        .totals .label { color: #6E6E73; }

        .totals .grand {
            border-top: 1px solid #1C1C1E;
            font-size: 14px;
            font-weight: bold;
            padding-top: 6px;
        }

        .grand-value { text-align: right; }

        /* Nota al pie */
        .doc-foot {
            margin-top: 12mm;
            padding-top: 5mm;
            border-top: 1px solid #E2E2E6;
            font-size: 8.5px;
            color: #6E6E73;
        }

        /* Marca de agua para documentos que no son una venta cobrada */
        .void-stamp {
            border: 2px solid #B0B0B6;
            color: #6E6E73;
            padding: 5px 12px;
            border-radius: 3px;
            display: inline-block;
            font-size: 9px;
            letter-spacing: 1px;
            text-transform: uppercase;
        }
    </style>

    @stack('styles')
</head>
<body>
    @yield('content')
</body>
</html>