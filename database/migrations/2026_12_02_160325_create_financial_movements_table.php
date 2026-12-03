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
        Schema::create('financial_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->enum('direction', ['income', 'expense']);
            $table->decimal('amount', 14, 2);
            $table->string('description', 255);
            $table->nullableMorphs('reference');
            $table->json('metadata')->nullable();
            $table->timestamp('transacted_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['business_id', 'transacted_at']);
            $table->index(['business_id', 'type', 'transacted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_movements');
    }
};
