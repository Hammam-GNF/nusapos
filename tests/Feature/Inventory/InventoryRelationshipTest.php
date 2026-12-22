<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_has_many_inventory_stocks_and_stock_movements(): void
    {
        $store = Store::factory()->create();
        $product = Product::factory()->create();

        InventoryStock::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'average_cost' => 15000,
        ]);

        StockMovement::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'movement_type' => 'purchase_in',
            'quantity' => 10,
            'stock_before' => 0,
            'stock_after' => 10,
        ]);

        $this->assertCount(1, $store->inventoryStocks);
        $this->assertCount(1, $store->stockMovements);
    }

    public function test_product_has_many_inventory_stocks_and_stock_movements(): void
    {
        $product = Product::factory()->create();

        $firstStore = Store::factory()->create();
        $secondStore = Store::factory()->create();

        foreach ([$firstStore, $secondStore] as $store) {
            InventoryStock::create([
                'store_id' => $store->id,
                'product_id' => $product->id,
                'quantity' => 10,
                'average_cost' => 15000,
            ]);

            StockMovement::create([
                'store_id' => $store->id,
                'product_id' => $product->id,
                'movement_type' => 'purchase_in',
                'quantity' => 10,
                'stock_before' => 0,
                'stock_after' => 10,
            ]);
        }

        $this->assertCount(2, $product->inventoryStocks);
        $this->assertCount(2, $product->stockMovements);
    }

    public function test_user_has_many_stock_movements(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $product = Product::factory()->create();

        StockMovement::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'movement_type' => 'purchase_in',
            'quantity' => 10,
            'stock_before' => 0,
            'stock_after' => 10,
        ]);

        $this->assertCount(1, $user->stockMovements);

        $this->assertTrue(
            $user->stockMovements->every(
                fn (StockMovement $movement) => $movement->user_id === $user->id
            )
        );
    }

    public function test_inventory_stock_belongs_to_store_and_product(): void
    {
        $store = Store::factory()->create();
        $product = Product::factory()->create();

        $inventoryStock = InventoryStock::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => 25,
            'average_cost' => 20000,
        ]);

        $this->assertEquals($store->id, $inventoryStock->store->id);
        $this->assertEquals($product->id, $inventoryStock->product->id);

        $this->assertTrue(
            $store->inventoryStocks->contains('id', $inventoryStock->id)
        );

        $this->assertTrue(
            $product->inventoryStocks->contains('id', $inventoryStock->id)
        );
    }

    public function test_stock_movement_belongs_to_store_product_and_user(): void
    {
        $store = Store::factory()->create();
        $product = Product::factory()->create();
        $user = User::factory()->create();

        $stockMovement = StockMovement::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'movement_type' => 'purchase_in',
            'quantity' => 10,
            'stock_before' => 0,
            'stock_after' => 10,
        ]);

        $this->assertEquals($store->id, $stockMovement->store->id);
        $this->assertEquals($product->id, $stockMovement->product->id);
        $this->assertEquals($user->id, $stockMovement->user->id);

        $this->assertTrue(
            $store->stockMovements->contains('id', $stockMovement->id)
        );

        $this->assertTrue(
            $product->stockMovements->contains('id', $stockMovement->id)
        );

        $this->assertTrue(
            $user->stockMovements->contains('id', $stockMovement->id)
        );
    }

    public function test_inventory_stock_preserves_decimal_quantity_precision(): void
    {
        $inventoryStock = InventoryStock::create([
            'store_id' => Store::factory()->create()->id,
            'product_id' => Product::factory()->create()->id,
            'quantity' => 12.345,
            'average_cost' => 15000,
        ]);

        $this->assertSame('12.345', $inventoryStock->quantity);
    }

    public function test_stock_movement_preserves_decimal_quantity_precision(): void
    {
        $stockMovement = StockMovement::create([
            'store_id' => Store::factory()->create()->id,
            'product_id' => Product::factory()->create()->id,
            'movement_type' => 'purchase_in',
            'quantity' => 3.125,
            'stock_before' => 0,
            'stock_after' => 3.125,
        ]);

        $this->assertSame('3.125', $stockMovement->quantity);
        $this->assertSame('0.000', $stockMovement->stock_before);
        $this->assertSame('3.125', $stockMovement->stock_after);
    }

    public function test_store_and_product_combination_must_be_unique_for_inventory_stock(): void
    {
        $store = Store::factory()->create();
        $product = Product::factory()->create();

        InventoryStock::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'average_cost' => 15000,
        ]);

        $this->expectException(QueryException::class);

        InventoryStock::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => 20,
            'average_cost' => 16000,
        ]);
    }
}
