<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->index(['business_id', 'user_id', 'start_time'], 'appointments_booking_lock_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unique(['business_id', 'phone'], 'customers_business_phone_unique');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_booking_lock_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_business_phone_unique');
        });
    }
};
