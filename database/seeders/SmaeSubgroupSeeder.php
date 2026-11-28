<?php

namespace Database\Seeders;

use App\Models\SmaeSubgroup;
use Illuminate\Database\Seeder;

/**
 * Subgrupos del SMAE con su aporte promedio por equivalente.
 * Fuente: SMAE 4.ª ed., tabla 2 "Aporte nutrimental promedio de los grupos".
 * Mismos valores que smae.py de la prueba de concepto.
 */
class SmaeSubgroupSeeder extends Seeder
{
    public const SUBGROUPS = [
        // code, grupo, subgrupo, etiqueta, kcal, proteína, lípidos, hidratos
        ['VER', 'Verduras', null, 'Verduras', 25, 2, 0, 4],
        ['FRU', 'Frutas', null, 'Frutas', 60, 0, 0, 15],
        ['CER_SG', 'Cereales y tubérculos', 'Sin grasa', 'Cereales sin grasa', 70, 2, 0, 15],
        ['CER_CG', 'Cereales y tubérculos', 'Con grasa', 'Cereales con grasa', 115, 2, 5, 15],
        ['LEG', 'Leguminosas', null, 'Leguminosas', 120, 8, 1, 20],
        ['AOA_MB', 'Alimentos de origen animal', 'Muy bajo aporte de grasa', 'Origen animal muy bajo en grasa', 40, 7, 1, 0],
        ['AOA_B', 'Alimentos de origen animal', 'Bajo aporte de grasa', 'Origen animal bajo en grasa', 55, 7, 3, 0],
        ['AOA_M', 'Alimentos de origen animal', 'Moderado aporte de grasa', 'Origen animal moderado en grasa', 75, 7, 5, 0],
        ['AOA_A', 'Alimentos de origen animal', 'Alto aporte de grasa', 'Origen animal alto en grasa', 100, 7, 8, 0],
        ['LEC_D', 'Leche', 'Descremada', 'Leche descremada', 95, 9, 2, 12],
        ['LEC_S', 'Leche', 'Semidescremada', 'Leche semidescremada', 110, 9, 4, 12],
        ['LEC_E', 'Leche', 'Entera', 'Leche entera', 150, 9, 8, 12],
        ['LEC_A', 'Leche', 'Con azúcar', 'Leche con azúcar', 200, 8, 5, 30],
        ['ACE_SP', 'Aceites y grasas', 'Sin proteína', 'Aceites y grasas sin proteína', 45, 0, 5, 0],
        ['ACE_CP', 'Aceites y grasas', 'Con proteína', 'Aceites y grasas con proteína', 70, 3, 5, 3],
        ['AZU_SG', 'Azúcares', 'Sin grasa', 'Azúcares sin grasa', 40, 0, 0, 10],
        ['AZU_CG', 'Azúcares', 'Con grasa', 'Azúcares con grasa', 85, 0, 5, 10],
        ['LIB', 'Alimentos libres en energía', null, 'Alimentos libres en energía', 0, 0, 0, 0],
    ];

    /** Grupos combinados que usan muchos nutriólogos (hallazgo del experimento del sprint 1). */
    public const COMBINED = [
        ['AOA', 'Alimentos de origen animal', 'Carne y sustitutos (cualquier aporte de grasa)', 75, 7, 5, 0, ['AOA_MB', 'AOA_B', 'AOA_M', 'AOA_A']],
        ['ACE', 'Aceites y grasas', 'Grasas (con o sin proteína)', 45, 0, 5, 0, ['ACE_SP', 'ACE_CP']],
        ['LEC', 'Leche', 'Leche (cualquier tipo)', 110, 9, 4, 12, ['LEC_D', 'LEC_S', 'LEC_E', 'LEC_A']],
        ['CER', 'Cereales y tubérculos', 'Cereales (con o sin grasa)', 70, 2, 0, 15, ['CER_SG', 'CER_CG']],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::SUBGROUPS as [$code, $group, $subgroup, $label, $kcal, $protein, $fat, $carbs]) {
            SmaeSubgroup::updateOrCreate(['code' => $code], [
                'group_name' => $group,
                'subgroup_name' => $subgroup,
                'label' => $label,
                'kcal' => $kcal,
                'protein_g' => $protein,
                'fat_g' => $fat,
                'carbs_g' => $carbs,
                'is_combined' => false,
                'members' => null,
                'sort_order' => ++$order,
            ]);
        }

        foreach (self::COMBINED as [$code, $group, $label, $kcal, $protein, $fat, $carbs, $members]) {
            SmaeSubgroup::updateOrCreate(['code' => $code], [
                'group_name' => $group,
                'subgroup_name' => null,
                'label' => $label,
                'kcal' => $kcal,
                'protein_g' => $protein,
                'fat_g' => $fat,
                'carbs_g' => $carbs,
                'is_combined' => true,
                'members' => $members,
                'sort_order' => ++$order,
            ]);
        }
    }
}
