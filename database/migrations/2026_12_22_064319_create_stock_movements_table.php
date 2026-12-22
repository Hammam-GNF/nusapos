<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();

            $table->foreignId('store_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('movement_type', 30);

            $table->decimal('quantity', 14, 3);
            $table->decimal('stock_before', 14, 3);
            $table->decimal('stock_after', 14, 3);

            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();

            $table->text('notes')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['store_id', 'product_id', 'created_at'],
                'stock_movements_store_product_created_index'
            );

            $table->index(
                ['reference_type', 'reference_id'],
                'stock_movements_reference_index'
            );
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE stock_movements
                ADD CONSTRAINT stock_movements_quantity_positive
                CHECK (quantity > 0)'
            );

            DB::statement(
                'ALTER TABLE stock_movements
                ADD CONSTRAINT stock_movements_stock_before_non_negative
                CHECK (stock_before >= 0)'
            );

            DB::statement(
                'ALTER TABLE stock_movements
                ADD CONSTRAINT stock_movements_stock_after_non_negative
                CHECK (stock_after >= 0)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
