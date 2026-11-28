<?php

namespace Database\Seeders;

use App\Models\Food;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Carga el catálogo de alimentos del SMAE desde database/data/smae_alimentos.csv
 * (164 alimentos revisados en el sprint 1, 21 de ellos yucatecos).
 */
class FoodSeeder extends Seeder
{
    public const CSV = 'data/smae_alimentos.csv';

    public function run(): void
    {
        $path = database_path(self::CSV);
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir {$path}");
        }

        $header = fgetcsv($handle, escape: '\\');

        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            $data = array_combine($header, $row);

            Food::updateOrCreate(['id' => (int) $data['id']], [
                'name' => $data['name'],
                'smae_subgroup_code' => $data['smae_subgroup_code'],
                'portion_quantity' => $data['portion_quantity'],
                'portion_unit' => $data['portion_unit'],
                'net_weight_g' => $data['net_weight_g'] !== '' ? (float) $data['net_weight_g'] : null,
                'kcal' => (float) $data['kcal'],
                'protein_g' => (float) $data['protein_g'],
                'fat_g' => (float) $data['fat_g'],
                'carbs_g' => (float) $data['carbs_g'],
                'region' => $data['region'],
                'is_vegetarian' => $data['is_vegetarian'] === '1',
                'source_page' => $data['source_page'] !== '' ? (int) $data['source_page'] : null,
            ]);
        }

        fclose($handle);
    }
}
