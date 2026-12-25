<?php

namespace Database\Seeders\Demo;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoExpenseSeeder extends Seeder
{
    public function run(): void
    {
        if (
            ! app()->environment('demo')
            || DB::connection()->getDatabaseName() !== 'nusapos_demo'
        ) {
            throw new RuntimeException(
                'Demo expense seeding is only allowed on nusapos_demo.'
            );
        }

        $store = Store::query()
            ->where('code', 'NUSA-DEMO')
            ->firstOrFail();

        $owner = User::query()
            ->where('email', 'owner@nusapos.test')
            ->firstOrFail();

        if (
            Expense::query()
                ->where('store_id', $store->id)
                ->exists()
        ) {
            throw new RuntimeException(
                'Expenses already exist. Seeding aborted.'
            );
        }

        $categories = ExpenseCategory::query()
            ->where('store_id', $store->id)
            ->where('is_active', true)
            ->get()
            ->keyBy('name');

        $methods = PaymentMethod::query()
            ->where('is_active', true)
            ->get()
            ->keyBy('code');

        $expenses = [
            [9, 'Utilities', 'cash', 25000, 'Daily store electricity'],
            [8, 'Transportation', 'cash', 15000, 'Supplier pickup transportation'],
            [7, 'Store Supplies', 'qris', 18000, 'Shopping bags and receipt paper'],
            [6, 'Maintenance', 'cash', 35000, 'Store cleaning supplies'],
            [5, 'Internet', 'transfer', 150000, 'Monthly internet subscription'],
            [4, 'Transportation', 'cash', 20000, 'Local delivery transportation'],
            [3, 'Store Supplies', 'qris', 22000, 'Packaging materials'],
            [2, 'Utilities', 'transfer', 50000, 'Electricity top-up'],
            [1, 'Maintenance', 'cash', 30000, 'Store equipment maintenance'],
            [0, 'Store Supplies', 'qris', 12000, 'Price labels and stationery'],
        ];

        foreach ($expenses as [, $category, $method]) {
            if (! $categories->has($category)) {
                throw new RuntimeException(
                    "Missing active expense category: {$category}."
                );
            }

            if (! $methods->has($method)) {
                throw new RuntimeException(
                    "Missing active payment method: {$method}."
                );
            }
        }

        DB::transaction(function () use (
            $expenses,
            $store,
            $owner,
            $categories,
            $methods
        ): void {
            foreach ($expenses as [
                $daysAgo,
                $category,
                $method,
                $amount,
                $description
            ]) {
                Expense::query()->create([
                    'store_id' => $store->id,
                    'expense_category_id' => $categories->get($category)->id,
                    'payment_method_id' => $methods->get($method)->id,
                    'created_by' => $owner->id,
                    'expense_date' => now()->subDays($daysAgo)->toDateString(),
                    'amount' => $amount,
                    'description' => $description,
                ]);
            }
        });
    }
}
