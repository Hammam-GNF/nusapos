<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('store_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->unsignedBigInteger('opening_balance');

            $table->unsignedBigInteger('expected_balance')
                ->nullable();

            $table->unsignedBigInteger('actual_balance')
                ->nullable();

            $table->bigInteger('difference')
                ->nullable();

            $table->string('status', 20)
                ->default('open');

            $table->timestamp('opened_at');

            $table->timestamp('closed_at')
                ->nullable();

            $table->text('closing_notes')
                ->nullable();

            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_shifts');
    }
};
