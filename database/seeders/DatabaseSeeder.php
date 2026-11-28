<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Catálogos de referencia (siempre).
        $this->call([
            SmaeSubgroupSeeder::class,
            FoodSeeder::class,
        ]);

        // Datos de demostración solo en local.
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
