<?php

namespace App\Support;

use Normalizer;

/**
 * Convierte texto libre en un identificador seguro para nombres de archivo.
 *
 * La necesidad real: los nombres de negocio llevan tilde ("Barbería Demo") y
 * viajan en cabeceras HTTP `Content-Disposition`, donde un acento o un salto de
 * línea rompe la cabecera. Con `iconv TRANSLIT` a secas el resultado sale mal:
 * en esta plataforma "Barbería" se convierte en `Barber'ia`, con apóstrofo y
 * la vocal acentuada descompuesta en vocal + acento combinante. Luego el
 * saneo final convierte ese acento en guion y el nombre queda `barber-ia-demo`.
 *
 * Por eso primero se descompone con NFD y se retiran los diacríticos, que es
 * el paso que falta, y solo después se aplica TRANSLIT como red de seguridad
 * para los caracteres que no tienen forma descomponible.
 */
final class AsciiSlug
{
    /** Separador usado entre palabras. */
    private const SEPARADOR = '-';

    /**
     * Genera el identificador a partir de un texto cualquiera.
     */
    public static function make(string $value, string $fallback = 'novasaas'): string
    {
        $normalizado = Normalizer::normalize($value, Normalizer::FORM_D);

        if ($normalizado === false) {
            // NFD falla con secuencias UTF-8 inválidas; se sigue con el
            // original en lugar de devolver cadena vacía.
            $normalizado = $value;
        }

        // \p{Mn} son las marcas no espaciales (acentos, diéresis, tildes),
        // que es exactamente lo que sobra tras NFD.
        $sinAcentos = preg_replace('/\p{Mn}+/u', '', $normalizado) ?? $normalizado;

        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $sinAcentos);

        // TRANSLIT puede fallar si la cadena tiene caracteres no conversibles.
        $ascii = $ascii === false ? $sinAcentos : $ascii;

        $ascii = strtolower(preg_replace('/[^A-Za-z0-9]+/', self::SEPARADOR, $ascii) ?? $fallback);

        // Se recorta por los dos lados: "  --- Barbería ---  " no debe dejar
        // guiones colgando en el nombre del archivo.
        $slug = trim($ascii, self::SEPARADOR);

        return $slug === '' ? $fallback : $slug;
    }
}
