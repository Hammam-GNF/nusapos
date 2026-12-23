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
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();

            // Parent sale
            $table->foreignId('sale_id')
                ->constrained()
                ->cascadeOnDelete();

            // Product reference
            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            // Product snapshots
            $table->string('product_name', 255);
            $table->string('sku', 100);

            // Quantity and pricing snapshots
            $table->decimal('quantity', 14, 3);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_cost');

            // Item discount and subtotal before item discount
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('subtotal');

            $table->timestamps();

            // Indexes
            $table->index(['sale_id', 'product_id']);
            $table->index('product_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
