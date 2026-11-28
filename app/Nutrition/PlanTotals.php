<?php

namespace App\Nutrition;

use App\Models\SmaeSubgroup;
use Illuminate\Support\Collection;

/**
 * Suma de un plan por equivalentes con el aporte promedio de la tabla 2 del SMAE.
 */
class PlanTotals
{
    public const KCAL_PER_GRAM = ['protein' => 4, 'fat' => 9, 'carbs' => 4];

    /** Rango de adecuación aceptable (porcentaje de la meta). */
    public const ADEQUACY_MIN = 95;

    public const ADEQUACY_MAX = 105;

    public function __construct(
        public readonly float $kcal,
        public readonly float $protein,
        public readonly float $fat,
        public readonly float $carbs,
        /** @var array<string, float> equivalentes por día de cada subgrupo */
        public readonly array $bySubgroup,
    ) {}

    /**
     * @param  array<string, array<string, float|int|string|null>>  $grid  tiempo => [código => equivalentes]
     * @param  Collection<string, SmaeSubgroup>|null  $subgroups  indexados por código
     */
    public static function fromGrid(array $grid, ?Collection $subgroups = null): self
    {
        $subgroups ??= SmaeSubgroup::all()->keyBy('code');
        $bySubgroup = [];

        foreach ($grid as $codes) {
            foreach ($codes as $code => $equivalents) {
                $value = is_numeric($equivalents) ? (float) $equivalents : 0.0;
                if ($value > 0 && $subgroups->has($code)) {
                    $bySubgroup[$code] = ($bySubgroup[$code] ?? 0) + $value;
                }
            }
        }

        $sum = fn (string $field) => round(array_sum(array_map(
            fn ($code, $eq) => $subgroups[$code]->{$field} * $eq,
            array_keys($bySubgroup),
            $bySubgroup,
        )), 1);

        return new self($sum('kcal'), $sum('protein_g'), $sum('fat_g'), $sum('carbs_g'), $bySubgroup);
    }

    /** Gramos de cada macronutrimento para una meta de kcal y sus porcentajes. */
    public static function macroGrams(float $targetKcal, float $proteinPct, float $fatPct, float $carbsPct): array
    {
        return [
            'protein' => round($targetKcal * $proteinPct / 100 / self::KCAL_PER_GRAM['protein'], 1),
            'fat' => round($targetKcal * $fatPct / 100 / self::KCAL_PER_GRAM['fat'], 1),
            'carbs' => round($targetKcal * $carbsPct / 100 / self::KCAL_PER_GRAM['carbs'], 1),
        ];
    }

    /** Porcentaje de adecuación (real / meta × 100). */
    public static function adequacy(float $actual, float $target): ?float
    {
        return $target > 0 ? round($actual / $target * 100, 1) : null;
    }

    public static function isAdequate(?float $pct): bool
    {
        return $pct !== null && $pct >= self::ADEQUACY_MIN && $pct <= self::ADEQUACY_MAX;
    }
}
