<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();

            $table->foreignId('sale_id')
                ->constrained('sales')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('return_number')->unique();
            $table->dateTime('return_date');
            $table->text('reason');
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status')->default('completed');

            $table->timestamps();

            $table->index(['sale_id', 'return_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_returns');
    }
};
