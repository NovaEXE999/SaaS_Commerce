<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configuración por negocio (jornada de la agenda, color de marca,
        // etc.) sin crear una tabla nueva por cada opción.
        Schema::table('businesses', function (Blueprint $table) {
            $table->json('settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('settings');
        });
    }
};
