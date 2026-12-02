<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'customer_id',
        'user_id',
        'service_id',
        'price',
        'start_time',
        'status',
        'justification',
        'client_approved',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'start_time' => 'datetime',
            'client_approved' => 'boolean',
        ];
    }

    /**
     * Normaliza la hora de la cita a la zona de la aplicación (UTC).
     *
     * El cast `datetime` de Eloquent escribe el reloj de pared tal cual, sin
     * convertir zona: una cita creada con un Carbon en America/Bogota
     * terminaba guardada como "09:00:00" y se releía después como las 09:00
     * de UTC, cinco horas antes de la hora real. Eso hacía que un cupo
     * ocupado siguiera apareciendo libre en la agenda pública.
     *
     * Convertir en el mutador deja la columna en UTC, que es como la
     * almacena la base, y cierra el problema para cualquier código que
     * cree citas (reserva pública, panel, seeder).
     */
    protected function startTime(): Attribute
    {
        return Attribute::make(
            set: function (mixed $value): mixed {
                if ($value === null || $value === '') {
                    return null;
                }

                return CarbonImmutable::parse($value)
                    ->setTimezone(config('app.timezone', 'UTC'))
                    ->format('Y-m-d H:i:s');
            },
        );
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class);
    }
}
