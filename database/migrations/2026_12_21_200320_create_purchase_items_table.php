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
        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('purchase_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            // Snapshot informasi produk saat Purchase Order dibuat.
            $table->string('product_name');
            $table->string('sku', 100);
            $table->string('unit_name', 50);
            $table->string('unit_abbreviation', 20);

            $table->decimal('quantity', 14, 3);
            $table->unsignedBigInteger('unit_cost');
            $table->unsignedBigInteger('subtotal');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
    }
};
