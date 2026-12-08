<?php

namespace Database\Seeders;

use App\Models\Trip;
use App\Models\TripExpense;
use Illuminate\Database\Seeder;

class TripSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Trip::factory()
            ->has(TripExpense::factory()->count(2), 'expenses')
            ->create();
    }
}
