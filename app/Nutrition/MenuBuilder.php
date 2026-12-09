<?php

namespace App\Nutrition;

use App\Models\Food;
use App\Models\Menu;
use App\Models\NutritionPlan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Arma un menú de platillos (regionales de Mérida, Yucatán, o los más razonables para el paciente)
 * a partir de los equivalentes de un plan.
 *
 * No usa IA: para cada tiempo de comida elige del {@see DishCatalog} el platillo que cubre más de sus
 * equivalentes y completa lo que falte con acompañamientos del catálogo SMAE. Cada equivalente del plan
 * queda asignado a exactamente un alimento, así que el menú suma lo mismo que el plan.
 * Se respetan los alimentos excluidos (alergias, intolerancias, no le gustan) y el vegetarianismo.
 */
class MenuBuilder
{
    /** Cobertura mínima (parte de los equivalentes del tiempo que cubre el platillo) para usarlo. */
    private const MIN_COVERAGE = 0.34;

    /** Orden en que se nombra un tiempo de comida sin platillo ("pollo con arroz…"). */
    private const NAMING_ORDER = ['AOA_MB', 'AOA_B', 'AOA_M', 'AOA_A', 'LEG', 'CER_SG', 'CER_CG', 'LEC_D', 'LEC_S', 'LEC_E', 'LEC_A', 'FRU', 'VER', 'ACE_SP', 'ACE_CP'];

    /**
     * @param  array<string, array<string, float|int|string>>  $grid  tiempo de comida => [código => equivalentes]
     * @param  Collection<int, Food>  $foods  catálogo completo
     * @param  array<int, int>  $excludedFoodIds  alimentos que el paciente no debe recibir
     * @param  int  $variant  0, 1, 2… da menús distintos para el mismo plan
     * @return array{meals: array<int, array{meal_time: string, dish_name: string, items: array<int, array{food: Food, equivalents: float}>}>, warnings: array<int, string>}
     */
    public static function build(
        array $grid,
        Collection $foods,
        array $excludedFoodIds = [],
        bool $vegetarian = false,
        string $region = 'general',
        int $variant = 0,
    ): array {
        $available = $foods
            ->reject(fn (Food $f) => in_array($f->id, $excludedFoodIds, true))
            ->when($vegetarian, fn ($c) => $c->filter(fn (Food $f) => $f->is_vegetarian));
        $byName = $available->keyBy('name');
        $byCode = $available->groupBy('smae_subgroup_code');

        $meals = [];
        $warnings = [];
        $usedDishes = [];
        $usedFoods = [];
        $sideTurn = [];

        $mealIndex = 0;
        foreach ($grid as $time => $rawCodes) {
            $codes = [];
            foreach ($rawCodes as $code => $eq) {
                if (is_numeric($eq) && (float) $eq > 0) {
                    $codes[$code] = (float) $eq;
                }
            }
            if ($codes === []) {
                continue;
            }

            $type = EquivalentSuggester::mealType($time);
            $dish = self::pickDish($codes, $type, $byName, $usedDishes, $usedFoods, $region, $variant);

            $items = [];
            $remaining = $codes;
            $dishName = null;
            if ($dish) {
                $usedDishes[] = $dish['name'];
                foreach ($dish['assigned'] as $code => $food) {
                    $usedFoods[$food->id] = true;
                    $items[] = ['food' => $food, 'equivalents' => $codes[$code]];
                    unset($remaining[$code]);
                }
                $first = array_values($dish['assigned'])[0] ?? null;
                $dishName = str_replace('{food}', $first ? Str::lower($first->name) : '', $dish['name']);
            }

            foreach ($remaining as $code => $eq) {
                $food = self::pickSide($code, $byName, $byCode, $sideTurn, $usedFoods, $variant + $mealIndex);
                if ($food === null) {
                    $warnings[] = "No hay alimentos permitidos del grupo {$code} para «{$time}»: revisa las exclusiones del paciente.";

                    continue;
                }
                $usedFoods[$food->id] = true;
                $items[] = ['food' => $food, 'equivalents' => $eq];
            }

            $meals[] = [
                'meal_time' => $time,
                'dish_name' => $dishName ?? self::nameFromItems($items, $time),
                'items' => $items,
            ];
            $mealIndex++;
        }

        return ['meals' => $meals, 'warnings' => $warnings];
    }

    /** Genera el menú de un plan y lo guarda como borrador (reemplaza el borrador de platillos anterior del mismo plan). */
    public static function createFor(NutritionPlan $plan, int $variant = 0): Menu
    {
        $patient = $plan->patient;
        $built = self::build(
            $plan->load('equivalents')->grid(),
            Food::all(),
            $patient->excludedFoods()->pluck('foods.id')->all(),
            (bool) $patient->is_vegetarian,
            (string) $patient->region_preference,
            $variant,
        );

        return DB::transaction(function () use ($plan, $built) {
            // Solo reemplaza sus propios borradores: nunca los de IA ni los aprobados.
            $plan->menus()->where('origin', 'auto')->where('status', 'draft')->get()->each->delete();

            $menu = $plan->menus()->create(['origin' => 'auto', 'status' => 'draft']);
            foreach ($built['meals'] as $order => $meal) {
                $row = $menu->meals()->create([
                    'meal_time' => $meal['meal_time'],
                    'dish_name' => $meal['dish_name'],
                    'meal_order' => $order,
                ]);
                foreach ($meal['items'] as $item) {
                    $row->items()->create(['food_id' => $item['food']->id, 'equivalents' => $item['equivalents']]);
                }
            }

            return $menu;
        });
    }

    /** @return array{name: string, assigned: array<string, Food>}|null */
    private static function pickDish(array $codes, int $type, Collection $byName, array $used, array $usedFoods, string $region, int $variant): ?array
    {
        $total = array_sum($codes);
        $candidates = [];

        foreach (DishCatalog::dishes() as $order => $dish) {
            if (! in_array($type, $dish['meals'], true)) {
                continue;
            }
            $assigned = self::matchSlots($dish['slots'], $codes, $byName, $usedFoods, $variant);
            if ($assigned === null) {
                continue;
            }
            $coverage = array_sum(array_map(fn ($code) => $codes[$code], array_keys($assigned))) / $total;
            if ($coverage < self::MIN_COVERAGE) {
                continue;
            }

            $score = $coverage
                + ($dish['region'] === $region || ($region === 'general' && $dish['region'] === 'yucateco') ? 0.15 : 0)
                - (in_array($dish['name'], $used, true) ? 0.6 : 0)
                - 0.08 * count(array_filter($assigned, fn (Food $f) => isset($usedFoods[$f->id])))
                - $order * 0.0001;
            $candidates[] = ['score' => $score, 'name' => $dish['name'], 'assigned' => $assigned];
        }

        if ($candidates === []) {
            return null;
        }
        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $candidates[$variant % min(3, count($candidates))];
    }

    /**
     * Asigna a cada ranura del platillo un subgrupo presente en el tiempo de comida y un alimento permitido.
     *
     * @return array<string, Food>|null código => alimento; null si falta una ranura obligatoria
     */
    private static function matchSlots(array $slots, array $codes, Collection $byName, array $usedFoods, int $variant): ?array
    {
        $assigned = [];
        foreach ($slots as $slot) {
            $best = null;
            foreach ($slot['options'] as $code => $names) {
                if (! isset($codes[$code]) || isset($assigned[$code])) {
                    continue;
                }
                $foods = array_values(array_filter(array_map(fn ($n) => $byName->get($n), $names)));
                if ($foods === []) {
                    continue;
                }
                $fresh = array_values(array_filter($foods, fn (Food $f) => ! isset($usedFoods[$f->id])));
                $foods = $fresh ?: $foods;
                if ($best === null || $codes[$code] > $codes[$best['code']]) {
                    $best = ['code' => $code, 'food' => $foods[$variant % count($foods)]];
                }
            }

            if ($best) {
                $assigned[$best['code']] = $best['food'];
            } elseif (! $slot['optional']) {
                return null;
            }
        }

        return $assigned === [] ? null : $assigned;
    }

    /** Alimento de acompañamiento para un subgrupo: primero los preferidos (rotando), luego cualquiera permitido. */
    private static function pickSide(string $code, Collection $byName, Collection $byCode, array &$turn, array $usedFoods, int $offset): ?Food
    {
        $preferred = array_values(array_filter(array_map(fn ($n) => $byName->get($n), DishCatalog::SIDES[$code] ?? [])));
        $pool = $preferred ?: $byCode->get($code, collect())
            ->sortBy([fn ($a, $b) => ($b->region === 'yucateco') <=> ($a->region === 'yucateco'), fn ($a, $b) => $a->name <=> $b->name])
            ->values()->all();

        if ($pool === []) {
            return null;
        }
        $fresh = array_values(array_filter($pool, fn (Food $f) => ! isset($usedFoods[$f->id])));
        $pool = $fresh ?: $pool;
        $turn[$code] = ($turn[$code] ?? -1) + 1;

        return $pool[($turn[$code] + $offset) % count($pool)];
    }

    private static function nameFromItems(array $items, string $time): string
    {
        usort($items, function ($a, $b) {
            $pa = array_search($a['food']->smae_subgroup_code, self::NAMING_ORDER, true);
            $pb = array_search($b['food']->smae_subgroup_code, self::NAMING_ORDER, true);

            return ($pa === false ? 99 : $pa) <=> ($pb === false ? 99 : $pb);
        });
        $names = array_map(fn ($i) => Str::lower($i['food']->name), array_slice($items, 0, 2));

        return $names === [] ? $time : Str::ucfirst(implode(' con ', $names));
    }
}
