<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['business_id', 'payment_method', 'created_at'], 'sales_biz_payment_created_idx');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->index(['business_id', 'status', 'updated_at'], 'appts_biz_status_updated_idx');
            $table->index(['business_id', 'status', 'start_time'], 'appts_biz_status_start_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index(['business_id', 'stock'], 'products_biz_stock_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->index(['business_id', 'created_at'], 'customers_biz_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('sales_biz_payment_created_idx');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appts_biz_status_updated_idx');
            $table->dropIndex('appts_biz_status_start_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_biz_stock_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_biz_created_idx');
        });
    }
};
