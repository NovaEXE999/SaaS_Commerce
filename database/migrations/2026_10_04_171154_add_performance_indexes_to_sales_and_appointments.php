<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // El dashboard agrupa ventas por business_id + fecha (gráfico de 7 días,
        // ventas de hoy vs ayer): índice compuesto para evitar full scans.
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['business_id', 'created_at']);
        });

        // La agenda ordena citas por business_id + start_time (próximas citas, turnero).
        Schema::table('appointments', function (Blueprint $table) {
            $table->index(['business_id', 'start_time']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'created_at']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'start_time']);
        });
    }
};
