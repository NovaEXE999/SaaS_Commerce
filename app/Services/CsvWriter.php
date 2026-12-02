<?php

namespace App\Services;

use App\Support\AsciiSlug;

/**
 * Escribe filas como CSV compatible con Excel en español.
 *
 * Dos detalles que parecen menores pero decides si el archivo sirve:
 *
 * 1. **BOM UTF-8** al principio. Sin él, Excel en Windows interpreta el
 *    archivo como Latin-1 y "Café" aparece como "CafÃ©".
 * 2. **Separador `;`** en vez de `,`. El separador por defecto de Excel en
 *    español es el punto y coma; con coma, la columna decimal de un monto
 *    "1.234,56" parte el archivo en dos a la mitad de cada celda.
 */
class CsvWriter
{
    /** Bytes que preceden al contenido para marcar UTF-8. */
    private const BOM = "\xEF\xBB\xBF";

    /**
     * Construye el contenido CSV completo.
     *
     * @param  list<string>  $headers
     * @param  iterable<int, list<mixed>>  $rows
     */
    public function build(array $headers, iterable $rows): string
    {
        $buffer = fopen('php://temp', 'r+');

        // El BOM se escribe aparte: fputcsv no lo emitiría porque lo
        // interpretaría como contenido de la primera celda.
        fwrite($buffer, self::BOM);
        fputcsv($buffer, $headers, ';', '"', '\\');

        foreach ($rows as $row) {
            fputcsv($buffer, array_map($this->normalize(...), $row), ';', '"', '\\');
        }

        rewind($buffer);
        $contenido = (string) stream_get_contents($buffer);
        fclose($buffer);

        return $contenido;
    }

    /**
     * Nombre de archivo saneado para cabecera HTTP.
     *
     * Se quitan acentos y caracteres no seguros porque algunos navegadores
     * y proxies recortan cabeceras con comillas o saltos de línea.
     */
    public function filename(string $base, string $extension = 'csv'): string
    {
        return AsciiSlug::make($base, 'reporte').'.'.$extension;
    }

    /**
     * Convierte un valor a algo que fputcsv pueda escribir sin romper.
     */
    private function normalize(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_float($value)) {
            // Sin separador de miles: en CSV los números van en bruto para
            // que la hoja los pueda sumar.
            return number_format($value, 2, '.', '');
        }

        return (string) $value;
    }
}
