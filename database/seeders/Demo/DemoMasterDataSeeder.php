<?php

namespace Database\Seeders\Demo;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoMasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::updateOrCreate(
            ['code' => 'NUSA-DEMO'],
            [
                'name' => 'Nusa Mart',
                'address' => 'Jl. Melati No. 12, Jakarta',
                'phone' => '0215550100',
                'email' => 'store@nusapos.test',
                'timezone' => 'Asia/Jakarta',
                'is_active' => true,
            ]
        );

        $users = [
            [
                'name' => 'Nusa Owner',
                'email' => 'owner@nusapos.test',
                'role' => 'owner',
            ],
            [
                'name' => 'Nusa Admin',
                'email' => 'admin@nusapos.test',
                'role' => 'admin',
            ],
            [
                'name' => 'Nusa Cashier',
                'email' => 'cashier@nusapos.test',
                'role' => 'cashier',
            ],
        ];

        foreach ($users as $data) {
            $role = Role::where('slug', $data['role'])->firstOrFail();

            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => 'NusaPOS-Demo-2026!',
                    'role_id' => $role->id,
                    'store_id' => $store->id,
                    'is_active' => true,
                ]
            );

            $user->forceFill([
                'email_verified_at' => now(),
            ])->save();
        }

        $categories = [
            'Beverages',
            'Snacks',
            'Instant Food',
            'Personal Care',
            'Household',
        ];

        foreach ($categories as $name) {
            Category::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'is_active' => true,
                ]
            );
        }

        $brands = [
            'Nusa Fresh',
            'Kita Foods',
            'Daily Bite',
            'Rasa Nusantara',
            'Pure Care',
            'Home Clean',
        ];

        foreach ($brands as $name) {
            Brand::firstOrCreate(
                ['name' => $name],
                ['is_active' => true]
            );
        }

        $suppliers = [
            [
                'name' => 'Nusa Beverage Distribution',
                'contact_person' => 'Rizal',
                'phone' => '081200000101',
                'email' => 'beverage@supplier.test',
                'address' => 'Jakarta',
            ],
            [
                'name' => 'Kita Food Supply',
                'contact_person' => 'Dina',
                'phone' => '081200000102',
                'email' => 'food@supplier.test',
                'address' => 'Bekasi',
            ],
            [
                'name' => 'Daily Household Supply',
                'contact_person' => 'Arif',
                'phone' => '081200000103',
                'email' => 'household@supplier.test',
                'address' => 'Depok',
            ],
        ];

        foreach ($suppliers as $supplier) {
            Supplier::updateOrCreate(
                ['name' => $supplier['name']],
                [...$supplier, 'is_active' => true]
            );
        }

        $customers = [
            'Andi Pratama',
            'Nadia Putri',
            'Rizky Mahendra',
            'Siti Rahma',
            'Dimas Saputra',
            'Ayu Lestari',
            'Fajar Ramadhan',
            'Maya Anggraini',
            'Bima Aditya',
            'Intan Permata',
        ];

        foreach ($customers as $index => $name) {
            $number = str_pad(
                (string) ($index + 1),
                3,
                '0',
                STR_PAD_LEFT
            );

            Customer::updateOrCreate(
                ['email' => "customer{$number}@example.test"],
                [
                    'name' => $name,
                    'phone' => "081200001{$number}",
                ]
            );
        }

        $products = [
            // Name, category, brand, unit, purchase price, selling price
            ['Mineral Water 600 ml', 'Beverages', 'Nusa Fresh', 'pcs', 2500, 4000],
            ['Mineral Water 1.5 L', 'Beverages', 'Nusa Fresh', 'pcs', 4500, 7000],
            ['Iced Tea Lemon', 'Beverages', 'Nusa Fresh', 'pcs', 3500, 6000],
            ['Chocolate Milk 250 ml', 'Beverages', 'Nusa Fresh', 'pcs', 5500, 8500],
            ['Coffee Latte 240 ml', 'Beverages', 'Nusa Fresh', 'pcs', 6500, 10000],

            ['Potato Chips Original', 'Snacks', 'Daily Bite', 'pcs', 6000, 9000],
            ['Potato Chips BBQ', 'Snacks', 'Daily Bite', 'pcs', 6000, 9500],
            ['Chocolate Wafer', 'Snacks', 'Daily Bite', 'pcs', 3500, 5500],
            ['Butter Cookies', 'Snacks', 'Kita Foods', 'box', 9000, 13500],
            ['Peanuts Roasted', 'Snacks', 'Rasa Nusantara', 'pcs', 4500, 7000],

            ['Instant Noodles Chicken', 'Instant Food', 'Kita Foods', 'pcs', 2500, 4000],
            ['Instant Noodles Curry', 'Instant Food', 'Kita Foods', 'pcs', 2700, 4500],
            ['Instant Noodles Fried', 'Instant Food', 'Kita Foods', 'pcs', 3000, 5000],
            ['Canned Sardines', 'Instant Food', 'Rasa Nusantara', 'pcs', 12000, 17500],
            ['Chili Sauce 200 ml', 'Instant Food', 'Rasa Nusantara', 'pcs', 6500, 10000],

            ['Bath Soap', 'Personal Care', 'Pure Care', 'pcs', 4000, 6500],
            ['Shampoo 170 ml', 'Personal Care', 'Pure Care', 'pcs', 12000, 18000],
            ['Toothpaste 100 g', 'Personal Care', 'Pure Care', 'pcs', 7500, 11500],
            ['Toothbrush', 'Personal Care', 'Pure Care', 'pcs', 3500, 6000],
            ['Hand Soap 250 ml', 'Personal Care', 'Pure Care', 'pcs', 8500, 13000],

            ['Dishwashing Liquid', 'Household', 'Home Clean', 'pcs', 6500, 10000],
            ['Laundry Detergent', 'Household', 'Home Clean', 'pcs', 11000, 16000],
            ['Tissue Box', 'Household', 'Home Clean', 'box', 5500, 8500],
            ['Floor Cleaner 450 ml', 'Household', 'Home Clean', 'pcs', 8000, 12000],
            ['Trash Bags', 'Household', 'Home Clean', 'box', 7000, 10500],
        ];

        foreach ($products as $index => $data) {
            [
                $name,
                $category,
                $brand,
                $unit,
                $purchasePrice,
                $sellingPrice,
            ] = $data;

            $sku = 'DEMO-'.str_pad(
                (string) ($index + 1),
                4,
                '0',
                STR_PAD_LEFT
            );

            Product::updateOrCreate(
                ['sku' => $sku],
                [
                    'name' => $name,
                    'category_id' => Category::where(
                        'slug',
                        Str::slug($category)
                    )->firstOrFail()->id,
                    'brand_id' => Brand::where(
                        'name',
                        $brand
                    )->firstOrFail()->id,
                    'unit_id' => Unit::where(
                        'abbreviation',
                        $unit
                    )->firstOrFail()->id,
                    'purchase_price' => $purchasePrice,
                    'selling_price' => $sellingPrice,
                    'is_active' => true,
                ]
            );
        }

        $expenseCategories = [
            'Utilities',
            'Transportation',
            'Store Supplies',
            'Maintenance',
            'Internet',
        ];

        foreach ($expenseCategories as $name) {
            ExpenseCategory::updateOrCreate(
                [
                    'store_id' => $store->id,
                    'name' => $name,
                ],
                ['is_active' => true]
            );
        }
    }
}
