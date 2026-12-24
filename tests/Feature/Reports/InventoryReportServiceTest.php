<?php

namespace Tests\Feature\Reports;

use App\Models\Category;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Store;
use App\Services\Reports\InventoryReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private InventoryReportService $service;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(InventoryReportService::class);
        $this->store = Store::factory()->create();
    }

    private function createStock(
        Product $product,
        float $quantity,
        int $averageCost,
        ?Store $store = null
    ): InventoryStock {
        return InventoryStock::create([
            'store_id' => ($store ?? $this->store)->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'average_cost' => $averageCost,
        ]);
    }

    public function test_summary_calculates_stock_statuses_and_inventory_value(): void
    {
        $healthy = Product::factory()->create();
        $low = Product::factory()->create();
        $zero = Product::factory()->create();
        $missing = Product::factory()->create();

        $inactive = Product::factory()->create([
            'is_active' => false,
        ]);

        $this->createStock($healthy, 10, 10000);
        $this->createStock($low, 5, 2000);
        $this->createStock($zero, 0, 3000);
        $this->createStock($inactive, 100, 50000);

        $summary = $this->service->summary($this->store->id);

        $this->assertEquals(4, $summary->total_products);
        $this->assertEquals(1, $summary->healthy_stock_products);
        $this->assertEquals(1, $summary->low_stock_products);
        $this->assertEquals(2, $summary->out_of_stock_products);
        $this->assertEquals(110000, $summary->total_inventory_value);
    }

    public function test_threshold_handles_decimal_quantities_and_boundaries(): void
    {
        $zero = Product::factory()->create();
        $fraction = Product::factory()->create();
        $boundary = Product::factory()->create();
        $above = Product::factory()->create();

        $this->createStock($zero, 0, 1000);
        $this->createStock($fraction, 0.5, 2000);
        $this->createStock($boundary, 5, 1000);
        $this->createStock($above, 5.001, 1000);

        $summary = $this->service->summary(
            storeId: $this->store->id,
            threshold: 5
        );

        $this->assertEquals(1, $summary->healthy_stock_products);
        $this->assertEquals(2, $summary->low_stock_products);
        $this->assertEquals(1, $summary->out_of_stock_products);
        $this->assertEquals(11001, $summary->total_inventory_value);

        $zeroThreshold = $this->service->summary(
            storeId: $this->store->id,
            threshold: 0
        );

        $this->assertEquals(3, $zeroThreshold->healthy_stock_products);
        $this->assertEquals(0, $zeroThreshold->low_stock_products);
        $this->assertEquals(1, $zeroThreshold->out_of_stock_products);
    }

    public function test_inventory_is_isolated_by_store(): void
    {
        $otherStore = Store::factory()->create();

        $sharedProduct = Product::factory()->create();
        $otherStoreOnly = Product::factory()->create();

        $this->createStock($sharedProduct, 2, 10000);
        $this->createStock($sharedProduct, 20, 5000, $otherStore);
        $this->createStock($otherStoreOnly, 8, 1000, $otherStore);

        $summary = $this->service->summary($this->store->id);

        $this->assertEquals(2, $summary->total_products);
        $this->assertEquals(1, $summary->low_stock_products);
        $this->assertEquals(1, $summary->out_of_stock_products);
        $this->assertEquals(0, $summary->healthy_stock_products);
        $this->assertEquals(20000, $summary->total_inventory_value);

        $products = $this->service
            ->products($this->store->id)
            ->getCollection()
            ->keyBy('id');

        $this->assertEquals(
            2,
            $products[$sharedProduct->id]->stock_quantity
        );

        $this->assertEquals(
            0,
            $products[$otherStoreOnly->id]->stock_quantity
        );

        $this->assertSame(
            'out_of_stock',
            $products[$otherStoreOnly->id]->stock_status
        );

        $otherSummary = $this->service->summary($otherStore->id);

        $this->assertEquals(2, $otherSummary->healthy_stock_products);
        $this->assertEquals(108000, $otherSummary->total_inventory_value);
    }

    public function test_products_are_ordered_by_stock_priority(): void
    {
        $healthy = Product::factory()->create(['name' => 'Alpha']);
        $low = Product::factory()->create(['name' => 'Bravo']);
        $out = Product::factory()->create(['name' => 'Charlie']);

        $this->createStock($healthy, 10, 1000);
        $this->createStock($low, 3, 1000);
        $this->createStock($out, 0, 1000);

        $products = $this->service->products($this->store->id);

        $this->assertSame(
            [$out->id, $low->id, $healthy->id],
            $products->getCollection()->pluck('id')->all()
        );

        $this->assertSame(
            ['out_of_stock', 'low_stock', 'healthy_stock'],
            $products->getCollection()->pluck('stock_status')->all()
        );
    }

    public function test_products_can_be_filtered_by_search_category_and_status(): void
    {
        $category = Category::factory()->create();
        $otherCategory = Category::factory()->create();

        $matching = Product::factory()->create([
            'name' => 'Arabica Coffee',
            'sku' => 'COFFEE-001',
            'barcode' => '123456789012',
            'category_id' => $category->id,
        ]);

        $other = Product::factory()->create([
            'name' => 'Green Tea',
            'category_id' => $otherCategory->id,
        ]);

        $inactive = Product::factory()->create([
            'name' => 'Inactive Coffee',
            'category_id' => $category->id,
            'is_active' => false,
        ]);

        $this->createStock($matching, 3, 10000);
        $this->createStock($other, 20, 5000);
        $this->createStock($inactive, 2, 1000);

        foreach (['Arabica', 'COFFEE-001', '123456789012'] as $search) {
            $products = $this->service->products(
                storeId: $this->store->id,
                search: $search,
                categoryId: $category->id,
                status: 'low_stock'
            );

            $this->assertSame(1, $products->total());

            $this->assertEquals(
                $matching->id,
                $products->first()->id
            );

            $this->assertEquals(
                30000,
                $products->first()->inventory_value
            );
        }

        $healthy = $this->service->products(
            storeId: $this->store->id,
            status: 'healthy_stock'
        );

        $this->assertSame(1, $healthy->total());
        $this->assertEquals($other->id, $healthy->first()->id);

        $out = $this->service->products(
            storeId: $this->store->id,
            status: 'out_of_stock'
        );

        $this->assertSame(0, $out->total());

        $summary = $this->service->summary($this->store->id);

        $this->assertEquals(2, $summary->total_products);
        $this->assertEquals(130000, $summary->total_inventory_value);
    }

    public function test_products_are_paginated(): void
    {
        Product::factory()->count(12)->create();

        $products = $this->service->products(
            storeId: $this->store->id,
            perPage: 10
        );

        $this->assertSame(12, $products->total());
        $this->assertSame(10, $products->count());
        $this->assertSame(2, $products->lastPage());
    }

    public function test_empty_inventory_returns_zero_summary(): void
    {
        $summary = $this->service->summary($this->store->id);

        $this->assertEquals(0, $summary->total_products);
        $this->assertEquals(0, $summary->healthy_stock_products);
        $this->assertEquals(0, $summary->low_stock_products);
        $this->assertEquals(0, $summary->out_of_stock_products);
        $this->assertEquals(0, $summary->total_inventory_value);

        $this->assertSame(
            0,
            $this->service->products($this->store->id)->total()
        );
    }
}
