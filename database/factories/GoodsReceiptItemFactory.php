<?php

namespace Database\Factories;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoodsReceiptItem>
 */
class GoodsReceiptItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->randomFloat(3, 0.001, 10);
        $unitCost = fake()->numberBetween(1000, 1000000);

        return [
            'goods_receipt_id' => GoodsReceipt::factory(),
            'purchase_item_id' => PurchaseItem::factory(),
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'subtotal' => (int) round($quantity * $unitCost),
        ];
    }
}
