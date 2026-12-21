<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    /**
     * Seed the application's units.
     */
    public function run(): void
    {
        $units = [
            [
                'name' => 'Pieces',
                'abbreviation' => 'pcs',
            ],
            [
                'name' => 'Kilogram',
                'abbreviation' => 'kg',
            ],
            [
                'name' => 'Gram',
                'abbreviation' => 'g',
            ],
            [
                'name' => 'Liter',
                'abbreviation' => 'l',
            ],
            [
                'name' => 'Box',
                'abbreviation' => 'box',
            ],
        ];

        foreach ($units as $unit) {
            Unit::updateOrCreate(
                ['abbreviation' => $unit['abbreviation']],
                ['name' => $unit['name']],
            );
        }
    }
}
