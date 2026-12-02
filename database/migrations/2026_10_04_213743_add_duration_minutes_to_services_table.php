<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La duración bloquea el cupo en la agenda: sin ella la reserva
        // pública no puede detectar solapamientos entre citas.
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_minutes')->nullable()
                ->after('price')
                ->comment('Duración en minutos; null usa el bloque de 30 min por defecto.');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('duration_minutes');
        });
    }
};
