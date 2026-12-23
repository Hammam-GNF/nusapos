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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            // Related sale and payment method
            $table->foreignId('sale_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('payment_method_id')
                ->constrained()
                ->restrictOnDelete();

            // Payment amounts (Rupiah)
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('received_amount')->nullable();
            $table->unsignedBigInteger('change_amount')->default(0);

            // Payment status and reference
            $table->string('status', 30)->default('paid');
            $table->string('reference_number', 150)->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['sale_id', 'status']);
            $table->index(['payment_method_id', 'paid_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
