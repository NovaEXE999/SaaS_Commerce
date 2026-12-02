<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Business;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Calcula los cupos horarios reales de un negocio para la reserva pública.
 *
 * La agenda pública antes usaba un <input type="datetime-local"> libre, lo
 * que permitía agendar en horarios cerrados, sobrepuestos o a las 3 de la
 * mañana. Este servicio reemplaza ese control por una lista de cupos que
 * el cliente elige de un selector, igual que reserva un vuelos.
 *
 * La jornada y la duración de corte se guardan como JSON en la columna
 * `settings` del negocio (ver BookingHours). Se de aquí un valor por
 * defecto razonable para negocios que aún no lo configuraron.
 */
class BookingAvailability
{
    /**
     * Jornada por defecto cuando el negocio no ha configurado la suya:
     * lunes a sábado de 09:00 a 19:00, en bloques de 30 minutos.
     *
     * @var array<string, array{open: string, close: string}>
     */
    private const DEFAULT_HOURS = [
        '1' => ['open' => '09:00', 'close' => '19:00'],
        '2' => ['open' => '09:00', 'close' => '19:00'],
        '3' => ['open' => '09:00', 'close' => '19:00'],
        '4' => ['open' => '09:00', 'close' => '19:00'],
        '5' => ['open' => '09:00', 'close' => '19:00'],
        '6' => ['open' => '09:00', 'close' => '19:00'],
        '7' => [],
    ];

    /** Bloque de agenda por defecto, en minutos. */
    private const DEFAULT_SLOT_MINUTES = 30;

    /**
     * Días hacia adelante que se ofrecen en el selector del landing.
     */
    private const HORIZON_DAYS = 14;

    /**
     * Estado que sigue reservando el cupo.
     *
     * 'cancelada' queda fuera a propósito: un turno cancelado libera el
     * horario y debe volver a aparecer como disponible.
     *
     * @var list<string>
     */
    private const BLOCKING_STATUSES = ['agendada', 'adelantada', 'completada'];

    /**
     * Zona horaria en la que el negocio opera.
     *
     * Importa porque la app corre en UTC: sin esto, una jornada de 09:00
     * se mostraría al cliente como 04:00 en Colombia y los cupos caerían
     * en horas imposibles. Se lee de la configuración del negocio y, si no
     * está, se usa la de la app.
     */
    public function timezoneFor(Business $business): string
    {
        $configured = $business->settings['timezone'] ?? null;

        if (is_string($configured) && in_array($configured, timezone_identifiers_list(), true)) {
            return $configured;
        }

        return config('app.timezone', 'UTC');
    }

    /**
     * "Ahora" en la zona del negocio.
     *
     * Todo el cálculo de cupos compara contra este instante, no contra el
     * `now()` global: si no, el filtro de horas pasadas deja pasar cupos.
     */
    private function nowFor(Business $business): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezoneFor($business));
    }

    /**
     * Días que aceptan reservas, indexados por día de la semana ISO.
     *
     * @return array<string, array{open: string, close: string}>
     */
    public function hoursFor(Business $business): array
    {
        $configured = $business->settings['hours'] ?? null;

        if (! is_array($configured) || $configured === []) {
            return self::DEFAULT_HOURS;
        }

        $normalized = [];

        foreach (self::DEFAULT_HOURS as $day => $fallback) {
            $entry = $configured[(string) $day] ?? null;

            if (! is_array($entry) || ! isset($entry['open'], $entry['close'])) {
                $normalized[$day] = $fallback;

                continue;
            }

            $normalized[$day] = [
                'open' => (string) $entry['open'],
                'close' => (string) $entry['close'],
            ];
        }

        return $normalized;
    }

    /**
     * Duración en minutos de un servicio.
     *
     * Lee `duration_minutes` si el negocio lo configuró; en caso contrario
     * cae al bloque por defecto.
     */
    public function durationFor(?Service $service): int
    {
        $configured = $service?->duration_minutes;

        if (is_numeric($configured) && (int) $configured > 0) {
            return (int) $configured;
        }

        return $this->slotMinutes();
    }

    public function slotMinutes(): int
    {
        return self::DEFAULT_SLOT_MINUTES;
    }

    /**
     * Días reservables desde hoy hasta el HORIZON_DAYS.
     *
     * Solo entra un día si abre y si al menos un profesional tiene un
     * cupo libre, para que el selector nunca muestre un día que al
     * terminar quede vacío.
     *
     * @param  list<int>  $professionalIds
     * @return list<CarbonImmutable>
     */
    public function bookableDays(Business $business, array $professionalIds): array
    {
        return $this->bookableDaysFrom($business, $professionalIds);
    }

    /**
     * Cupos libres de un profesional para una fecha concreta.
     *
     * @return list<array{value: string, label: string}>
     */
    public function slotsFor(Business $business, int $userId, CarbonInterface $date, ?Service $service = null): array
    {
        $date = $this->localDate($business, $date);
        $busy = $this->busyIntervals($business, [$userId], $date);

        return $this->computeSlots($business, $userId, $date, $service, $busy[$userId] ?? []);
    }

    /**
     * Reinterpreta una fecha como un día calendario en la zona del negocio.
     *
     * La fecha llega parseada en la zona de la app (UTC), así que un
     * "2026-10-05" ya viene como el 4 de octubre a las 19:00 en Bogotá.
     * Trabajar con las componentes evita que la jornada se aplique al día
     * anterior, que es lo que pasaba al convertir la zona.
     */
    private function localDate(Business $business, CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::create(
            $date->year,
            $date->month,
            $date->day,
            0,
            0,
            0,
            $this->timezoneFor($business),
        );
    }

    /**
     * Días con al menos un cupo libre, calculados con una sola consulta.
     *
     * Cargar día por día multiplicaría las consultas por el número de
     * profesionales, así que aquí se traen todos los turnos del horizonte
     * de una vez y se filtra en memoria.
     *
     * @param  list<int>  $professionalIds
     * @return list<CarbonImmutable>
     */
    private function bookableDaysFrom(Business $business, array $professionalIds): array
    {
        $hours = $this->hoursFor($business);
        $timezone = $this->timezoneFor($business);
        $today = CarbonImmutable::today($timezone);
        $horizon = $today->addDays(self::HORIZON_DAYS);

        $busy = $this->busyIntervals(
            $business,
            $professionalIds,
            $today,
            $horizon,
        );

        $days = [];

        for ($offset = 0; $offset < self::HORIZON_DAYS; $offset++) {
            $day = $today->addDays($offset);

            if (($hours[$day->dayOfWeekIso] ?? []) === []) {
                continue;
            }

            $hasFree = false;

            foreach ($professionalIds as $professionalId) {
                if ($this->computeSlots($business, $professionalId, $day, null, $busy[$professionalId] ?? []) !== []) {
                    $hasFree = true;

                    break;
                }
            }

            if ($hasFree) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * Calcula los cupos a partir de intervalos ya conocidos.
     *
     * Se separa de las consultas para poder reutilizar la misma lógica en
     * el endpoint de disponibilidad y en el listado de días.
     *
     * @param  list<array{start: CarbonImmutable, end: CarbonImmutable}>  $busy
     * @return list<array{value: string, label: string}>
     */
    private function computeSlots(
        Business $business,
        int $userId,
        CarbonInterface $date,
        ?Service $service,
        array $busy,
    ): array {
        $hours = $this->hoursFor($business)[$date->dayOfWeekIso] ?? [];

        if ($hours === []) {
            return [];
        }

        $duration = $this->durationFor($service);
        $step = $this->slotMinutes();
        $open = $this->atTime($business, $date, $hours['open']);
        $close = $this->atTime($business, $date, $hours['close']);
        $now = $this->nowFor($business);

        $slots = [];

        // El último bloque tiene que caber entero antes del cierre.
        for ($cursor = $open; $cursor->addMinutes($duration) <= $close; $cursor = $cursor->addMinutes($step)) {
            if ($cursor < $now) {
                continue;
            }

            $slotEnd = $cursor->addMinutes($duration);

            // $busy viene en UTC desde la base de datos; comparar contra
            // cursores en zona local exige normalizar ambos a instantes.
            $overlaps = collect($busy)->contains(
                fn (array $interval): bool => $cursor < $interval['end'] && $slotEnd > $interval['start'],
            );

            if ($overlaps) {
                continue;
            }

            $slots[] = [
                'value' => $cursor->toIso8601String(),
                'label' => $cursor->translatedFormat('g:i A'),
            ];
        }

        return $slots;
    }

    /**
     * Intervalos ocupados, agrupados por profesional.
     *
     * Los servicios se cargan con `with` para no disparar una consulta por
     * cita, y todo el rango se trae en una sola consulta.
     *
     * @param  list<int>  $professionalIds
     * @return array<int, list<array{start: CarbonImmutable, end: CarbonImmutable}>>
     */
    private function busyIntervals(
        Business $business,
        array $professionalIds,
        CarbonInterface $from,
        ?CarbonInterface $to = null,
    ): array {
        if ($professionalIds === []) {
            return [];
        }

        $to ??= $from->endOfDay();

        $timezone = $this->timezoneFor($business);

        return Appointment::with('service:id,duration_minutes')
            ->where('business_id', $business->id)
            ->whereIn('user_id', $professionalIds)
            ->whereIn('status', self::BLOCKING_STATUSES)
            // El rango se compara en UTC porque start_time se guarda en UTC,
            // pero los límites del día se calculan en zona del negocio.
            ->whereBetween('start_time', [
                $from->setTimezone('UTC')->startOfDay(),
                $to->setTimezone('UTC')->endOfDay(),
            ])
            ->get()
            ->groupBy('user_id')
            ->map(function ($appointments) use ($timezone) {
                return $appointments
                    ->map(function (Appointment $appointment) use ($timezone): array {
                        // start_time llega en UTC; se pasa a la zona del
                        // negocio para que la comparación con los cupos sea
                        // consistente.
                        $start = CarbonImmutable::parse($appointment->start_time)
                            ->setTimezone($timezone);

                        // Sin servicio no hay duración declarada, así que se
                        // usa el bloque por defecto para no solapar turnos.
                        return [
                            'start' => $start,
                            'end' => $start->addMinutes($this->durationFor($appointment->service)),
                        ];
                    })
                    ->values()
                    ->all();
            })
            ->all();
    }

    /**
     * Convierte una fecha más una hora "HH:MM" en un instante, interpretado
     * en la zona horaria del negocio.
     *
     * Se fija la zona de forma explícita en vez de confiar en la del
     * servidor, porque el servidor guarda en UTC y el negocio piensa en
     * hora local.
     */
    private function atTime(Business $business, CarbonInterface $date, string $time): CarbonImmutable
    {
        [$hour, $minute] = array_pad(array_map('intval', explode(':', $time)), 2, 0);

        /*
         * Se reconstruye el instante desde las componentes de calendario en
         * lugar de usar setTimezone: convertir desplazaría el día. Un
         * "2026-10-05" interpretado en UTC y luego movido a Bogotá
         * (−05:00) caería en el 4 de octubre a las 19:00, y la jornada
         * se aplicaría al día equivocado.
         */
        return CarbonImmutable::create(
            $date->year,
            $date->month,
            $date->day,
            $hour,
            $minute,
            0,
            $this->timezoneFor($business),
        );
    }
}
