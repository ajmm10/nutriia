<?php

namespace App\Nutrition;

use App\Models\SmaeSubgroup;
use Illuminate\Support\Collection;

/**
 * Sugiere equivalentes del SMAE por tiempo de comida a partir de la meta de macronutrimentos.
 *
 * Es un cálculo determinista (no usa IA): parte de una base de verduras, fruta, leguminosas y lácteo,
 * y ajusta en pasos de 0.5 equivalentes cereales, proteína animal, grasas (y los demás grupos con tope)
 * hasta acercarse lo más posible a los gramos de proteínas, lípidos e hidratos de la meta.
 * Después reparte cada grupo entre los tiempos de comida según un patrón habitual.
 * Es un punto de partida: el nutriólogo lo revisa y lo ajusta.
 */
class EquivalentSuggester
{
    private const STEP = 0.5;

    /** Equivalentes por día [mínimo, máximo] de los grupos que el algoritmo puede mover. */
    private const LIMITS = [
        'VER' => [3, 6],
        'FRU' => [2, 4],
        'CER_SG' => [0, 16],
        'LEG' => [0, 2],
        'AOA_B' => [0, 12],
        'LEC_D' => [0, 2],
        'ACE_SP' => [0, 8],
    ];

    /** Peso de cada grupo por tipo de tiempo de comida: desayuno, colación, comida, cena. */
    private const PATTERN = [
        'VER' => [0.5, 0, 2, 1.5],
        'FRU' => [1, 1.5, 1, 0.5],
        'CER_SG' => [2, 0.5, 3, 1.5],
        'LEG' => [0.5, 0, 2, 1],
        'AOA_B' => [1, 0, 2, 1.5],
        'LEC_D' => [1, 0.5, 0, 0.5],
        'ACE_SP' => [1, 0, 2, 1],
    ];

    /**
     * @param  Collection<string, SmaeSubgroup>  $subgroups  indexados por código
     * @param  array<int, string>  $mealTimes  nombres de los tiempos de comida
     * @return array<int, array<string, string>> grid[índice del tiempo][código] = equivalentes
     */
    public static function suggest(
        float $targetKcal,
        float $proteinPct,
        float $fatPct,
        float $carbsPct,
        array $mealTimes,
        Collection $subgroups,
        bool $vegetarian = false,
    ): array {
        if ($targetKcal <= 0 || $mealTimes === []) {
            return [];
        }

        $goal = PlanTotals::macroGrams($targetKcal, $proteinPct, $fatPct, $carbsPct);
        $perDay = self::dailyEquivalents($goal, $targetKcal, $subgroups, $vegetarian);

        return self::distribute($perDay, $mealTimes);
    }

    /** @return array<string, float> equivalentes por día de cada grupo */
    private static function dailyEquivalents(array $goal, float $targetKcal, Collection $subgroups, bool $vegetarian): array
    {
        $limits = self::LIMITS;
        if ($vegetarian) {
            // Sin carne: la proteína sale de leguminosas y lácteos.
            $limits['AOA_B'] = [0, 0];
            $limits['LEG'] = [1, 6];
            $limits['LEC_D'] = [1, 4];
        }
        $limits = array_filter($limits, fn ($l, $code) => $subgroups->has($code), ARRAY_FILTER_USE_BOTH);

        $low = $targetKcal < 1400;
        $eq = [
            'VER' => $low ? 3.0 : 4.0,
            'FRU' => $low ? 2.0 : 3.0,
            'LEG' => 1.0,
            'LEC_D' => 1.0,
        ];
        foreach (array_keys($limits) as $code) {
            $eq[$code] ??= 0.0;
            $eq[$code] = min(max($eq[$code], $limits[$code][0]), $limits[$code][1]);
        }
        $eq = array_intersect_key($eq, $limits);

        $cost = function (array $current) use ($goal, $subgroups): float {
            $t = PlanTotals::fromGrid(['x' => $current], $subgroups);

            return (($t->protein - $goal['protein']) / max($goal['protein'], 1)) ** 2
                + (($t->fat - $goal['fat']) / max($goal['fat'], 1)) ** 2
                + (($t->carbs - $goal['carbs']) / max($goal['carbs'], 1)) ** 2;
        };

        // Búsqueda local: mover un grupo ±0.5 mientras mejore el ajuste a la meta.
        $best = $cost($eq);
        for ($i = 0; $i < 400; $i++) {
            $move = null;
            foreach ($limits as $code => [$min, $max]) {
                foreach ([self::STEP, -self::STEP] as $delta) {
                    $next = $eq[$code] + $delta;
                    if ($next < $min || $next > $max) {
                        continue;
                    }
                    $candidate = $eq;
                    $candidate[$code] = $next;
                    $c = $cost($candidate);
                    if ($c < $best - 1e-9) {
                        $best = $c;
                        $move = [$code, $next];
                    }
                }
            }
            if ($move === null) {
                break;
            }
            $eq[$move[0]] = $move[1];
        }

        return array_filter($eq, fn ($v) => $v > 0);
    }

    /** @return array<int, array<string, string>> */
    private static function distribute(array $perDay, array $mealTimes): array
    {
        $types = array_map(fn ($name) => self::mealType($name), $mealTimes);
        $grid = array_fill(0, count($mealTimes), []);

        foreach ($perDay as $code => $total) {
            $weights = array_map(fn ($type) => self::PATTERN[$code][$type] ?? 0, $types);
            if (array_sum($weights) <= 0) {
                $weights = array_fill(0, count($mealTimes), 1);
            }

            foreach (self::allocate($total, $weights) as $i => $amount) {
                if ($amount > 0) {
                    $grid[$i][$code] = (string) $amount;
                }
            }
        }

        return $grid;
    }

    /**
     * Reparte $total en pasos de 0.5 según los pesos (método del mayor resto).
     *
     * @param  array<int, float|int>  $weights
     * @return array<int, float>
     */
    private static function allocate(float $total, array $weights): array
    {
        $units = (int) round($total / self::STEP);
        $sum = array_sum($weights);
        $given = [];
        $remainders = [];

        foreach ($weights as $i => $w) {
            $exact = $units * $w / $sum;
            $given[$i] = (int) floor($exact);
            $remainders[$i] = $exact - $given[$i];
        }

        $left = $units - array_sum($given);
        arsort($remainders);
        foreach (array_keys($remainders) as $i) {
            if ($left <= 0) {
                break;
            }
            if ($weights[$i] > 0) {
                $given[$i]++;
                $left--;
            }
        }

        return array_map(fn ($u) => $u * self::STEP, $given);
    }

    /** 0 desayuno · 1 colación · 2 comida · 3 cena (lo no reconocido cuenta como colación). */
    public static function mealType(string $name): int
    {
        $name = mb_strtolower($name);

        return match (true) {
            str_contains($name, 'desayuno') => 0,
            str_contains($name, 'cena') => 3,
            str_contains($name, 'colaci'), str_contains($name, 'snack') => 1,
            str_contains($name, 'comida') => 2,
            default => 1,
        };
    }
}
