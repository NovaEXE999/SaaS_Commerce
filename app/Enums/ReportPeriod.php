<?php

namespace App\Enums;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Periodos disponibles para el reporte financiero y sus exportaciones.
 *
 * Cada caso sabe resolver el rango [desde, hasta) que representa. El rango
 * se calcula siempre sobre la zona horaria del negocio, no sobre la del
 * servidor: si no, un corte de "hoy" incluiría o excluiría horas equivocadas
 * según dónde esté desplegada la app.
 *
 * `trimestral`, `bimestral` y `semestral` parten del año natural en lugar de
 * usar funciones relativas de Carbon, para que el corte sea estable entre
 * ejecuciones dentro del mismo periodo.
 */
enum ReportPeriod: string
{
    case Diario = 'diario';
    case Semanal = 'semanal';
    case Mensual = 'mensual';
    case Trimestral = 'trimestral';
    case Bimestral = 'bimestral';
    case Semestral = 'semestral';
    case Anual = 'anual';
    case Personalizado = 'personalizado';

    /**
     * Rango [desde, hasta) para una fecha de referencia.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(CarbonInterface $reference, string $timezone = 'UTC'): array
    {
        $ref = CarbonImmutable::instance($reference)->setTimezone($timezone);

        return match ($this) {
            // El día cierra a medianoche siguiente: una venta de las 23:50
            // pertenece al día en curso, no al siguiente.
            self::Diario => [
                $ref->startOfDay(),
                $ref->addDay()->startOfDay(),
            ],

            self::Semanal => [
                $ref->startOfWeek(),
                $ref->addWeek()->startOfWeek(),
            ],

            self::Mensual => [
                $ref->startOfMonth(),
                $ref->addMonth()->startOfMonth(),
            ],

            self::Trimestral => [
                $ref->startOfQuarter(),
                $ref->addQuarter()->startOfQuarter(),
            ],

            // Carbon no tiene startOfBimonth, así que el mes inicial se
            // calcula: los bimestres arrancan en los meses impares
            // (ene, mar, may, jul, sep, nov).
            self::Bimestral => [
                $ref->startOfYear()
                    ->addMonthsNoOverflow($this->bimonthIndex($ref)),
                $ref->startOfYear()
                    ->addMonthsNoOverflow($this->bimonthIndex($ref) + 2)
                    ->startOfMonth(),
            ],

            // Carbon tampoco tiene startOfHalfYear: los semestres arrancan
            // en enero y julio.
            self::Semestral => [
                $ref->startOfYear()
                    ->addMonthsNoOverflow(((int) $ref->month - 1) < 6 ? 0 : 6),
                $ref->startOfYear()
                    ->addMonthsNoOverflow(((int) $ref->month - 1) < 6 ? 6 : 12)
                    ->startOfMonth(),
            ],

            self::Anual => [
                $ref->startOfYear(),
                $ref->addYear()->startOfYear(),
            ],

            // El rango lo fija el caller; aquí se devuelve el día completo
            // como fallback para que nunca quede un rango abierto.
            self::Personalizado => [
                $ref->startOfDay(),
                $ref->addDay()->startOfDay(),
            ],
        };
    }

    /**
     * Mes (base 0) en el que arranca el bimestre de la fecha dada.
     *
     * Enero es el mes 1 y arranca su propio bimestre, así que cero-based
     * queda en 0; octubre es el mes 10 y arranca el bimestre de
     * septiembre, que en base 0 es 8.
     */
    private function bimonthIndex(CarbonInterface $reference): int
    {
        $mesBaseCero = (int) $reference->month - 1;

        return $mesBaseCero - ($mesBaseCero % 2);
    }

    /** Etiqueta corta para la interfaz. */
    public function label(): string
    {
        return match ($this) {
            self::Diario => 'Diario',
            self::Semanal => 'Semanal',
            self::Mensual => 'Mensual',
            self::Trimestral => 'Trimestral',
            self::Bimestral => 'Bimestral',
            self::Semestral => 'Semestral',
            self::Anual => 'Anual',
            self::Personalizado => 'Personalizado',
        };
    }

    /** Etiqueta del selector con el rango ya resuelto, p. ej. "Mensual · oct". */
    public function labelWithRange(CarbonInterface $reference, string $timezone = 'UTC'): string
    {
        [$desde, $hasta] = $this->range($reference, $timezone);

        if ($this === self::Diario) {
            return $this->label().' · '.$desde->translatedFormat('d/m/Y');
        }

        if ($this === self::Anual) {
            return $this->label().' · '.$desde->year;
        }

        return sprintf(
            '%s · %s – %s',
            $this->label(),
            $desde->translatedFormat('d/m/Y'),
            $hasta->subDay()->translatedFormat('d/m/Y'),
        );
    }

    /** Periodos que se ofrecen en el selector, excluyendo el personalizado. */
    public static function selectors(): array
    {
        return [
            self::Diario,
            self::Semanal,
            self::Mensual,
            self::Trimestral,
            self::Bimestral,
            self::Semestral,
            self::Anual,
        ];
    }

    /** Nombre de archivo con sufijo, p. ej. "mensual-2026-10". */
    public function slug(CarbonInterface $reference, string $timezone = 'UTC'): string
    {
        [$desde] = $this->range($reference, $timezone);

        return match ($this) {
            self::Diario => $desde->format('Y-m-d'),
            self::Anual => $desde->format('Y'),
            default => $desde->format('Y-m'),
        };
    }
}
