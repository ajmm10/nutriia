<?php

namespace App\Nutrition\Ai;

use App\Models\Food;
use App\Models\Menu;
use App\Models\NutritionPlan;
use App\Models\SmaeSubgroup;
use App\Nutrition\PlanTotals;
use Illuminate\Support\Collection;

/**
 * Valida un menú propuesto por la IA contra el plan de equivalentes del nutriólogo.
 *
 * Formato esperado: {"tiempos":[{"tiempo","platillo","alimentos":[{"id","equivalentes"}]}]}.
 * Los mensajes de error van en español y son específicos porque se reenvían a la IA en el reintento.
 */
class MenuValidator
{
    /** Subgrupo de alimentos libres en energía: no cuentan para las sumas. */
    public const FREE_CODE = 'LIB';

    /** Desviación máxima de kcal reales contra el plan antes de avisar. */
    public const KCAL_TOLERANCE = 0.10;

    /** Veces que un alimento puede aparecer en el día antes de avisar. */
    public const MAX_REPEATS = 2;

    /** Mínimo de alimentos regionales para un paciente con preferencia yucateca. */
    public const MIN_REGIONAL = 2;

    private const EPSILON = 1e-6;

    /**
     * @param  array<string, array<string, float>>  $plan  tiempo => [código => equivalentes], solo valores > 0, en orden
     * @param  Collection<int, Food>  $foods  catálogo completo, indexado por id
     * @param  Collection<string, SmaeSubgroup>  $subgroups  indexados por código
     * @param  array<int, int>  $excludedIds
     */
    public function __construct(
        public readonly array $plan,
        public readonly Collection $foods,
        public readonly Collection $subgroups,
        public readonly array $excludedIds = [],
        public readonly bool $vegetarian = false,
        public readonly string $region = 'general',
        public readonly float $planKcal = 0,
    ) {}

    public static function forPlan(NutritionPlan $plan): self
    {
        $plan->loadMissing(['equivalents', 'patient']);
        $patient = $plan->patient;
        $subgroups = SmaeSubgroup::all()->keyBy('code');

        $grid = [];
        foreach ($plan->grid() as $time => $codes) {
            $codes = array_filter(array_map('floatval', $codes), fn (float $eq) => $eq > 0);
            if ($codes !== []) {
                // Orden del SMAE dentro de cada tiempo (verduras, frutas, cereales…).
                uksort($codes, fn ($a, $b) => ($subgroups->get($a)?->sort_order ?? 999) <=> ($subgroups->get($b)?->sort_order ?? 999));
                $grid[$time] = $codes;
            }
        }

        return new self(
            plan: $grid,
            foods: Food::all()->keyBy('id'),
            subgroups: $subgroups,
            excludedIds: $patient->excludedFoods()->pluck('foods.id')->map(fn ($id) => (int) $id)->all(),
            vegetarian: (bool) $patient->is_vegetarian,
            region: (string) $patient->region_preference,
            planKcal: PlanTotals::fromGrid($grid, $subgroups)->kcal,
        );
    }

    /** Alimentos que el paciente puede recibir (sin excluidos; solo vegetarianos si aplica). */
    public function allowedFoods(): Collection
    {
        return $this->foods->filter(fn (Food $food) => $this->isAllowed($food));
    }

    public function isAllowed(Food $food): bool
    {
        return ! in_array((int) $food->id, $this->excludedIds, true)
            && (! $this->vegetarian || $food->is_vegetarian);
    }

    /** Códigos de subgrupo que cuentan para un código del plan (el mismo, o los miembros si es combinado). */
    public function memberCodes(string $planCode): array
    {
        return $this->subgroups->get($planCode)?->memberCodes() ?? [$planCode];
    }

    /**
     * Código del plan al que cuenta un alimento en un tiempo: su propio subgrupo, o el grupo combinado que lo incluye.
     *
     * @param  array<string, float>  $mealCodes
     */
    public function planCodeFor(Food $food, array $mealCodes): ?string
    {
        if (isset($mealCodes[$food->smae_subgroup_code])) {
            return $food->smae_subgroup_code;
        }
        foreach (array_keys($mealCodes) as $code) {
            if (in_array($food->smae_subgroup_code, $this->memberCodes($code), true)) {
                return $code;
            }
        }

        return null;
    }

    /** Nombre del subgrupo para los mensajes: "Cereales sin grasa". */
    public function label(string $code): string
    {
        return $this->subgroups->get($code)?->label ?? $code;
    }

    /** Convierte un menú guardado al mismo formato que entrega la IA, para volver a validarlo. */
    public static function toArray(Menu $menu): array
    {
        $menu->loadMissing('meals.items');

        return ['tiempos' => $menu->meals->map(fn ($meal) => [
            'tiempo' => $meal->meal_time,
            'platillo' => (string) $meal->dish_name,
            'alimentos' => $meal->items->map(fn ($item) => ['id' => (int) $item->food_id, 'equivalentes' => (float) $item->equivalents])->all(),
        ])->all()];
    }

    public function validateMenu(Menu $menu): MenuValidation
    {
        return $this->validate(self::toArray($menu));
    }

    public function validate(mixed $menu): MenuValidation
    {
        $errors = [];

        if (! is_array($menu) || ! isset($menu['tiempos']) || ! is_array($menu['tiempos']) || ! array_is_list($menu['tiempos'])) {
            return $this->invalid(['La respuesta no tiene la estructura esperada: {"tiempos":[{"tiempo","platillo","alimentos":[{"id","equivalentes"}]}]}.']);
        }

        // Nombre en minúsculas => nombre del plan.
        $planTimes = [];
        foreach (array_keys($this->plan) as $time) {
            $planTimes[self::key($time)] = $time;
        }

        $seen = [];
        $meals = [];
        foreach ($menu['tiempos'] as $i => $meal) {
            $n = $i + 1;
            if (! is_array($meal) || ! isset($meal['tiempo']) || ! is_string($meal['tiempo']) || trim($meal['tiempo']) === '') {
                $errors[] = "El tiempo número {$n} no tiene el campo \"tiempo\".";

                continue;
            }
            $time = trim($meal['tiempo']);
            $key = self::key($time);
            if (! isset($planTimes[$key])) {
                $errors[] = "El tiempo «{$time}» no está en el plan; usa solo: ".implode(', ', array_keys($this->plan)).'.';

                continue;
            }
            $time = $planTimes[$key];
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            if ($seen[$key] === 2) {
                $errors[] = "El tiempo «{$time}» aparece más de una vez; debe aparecer exactamente una vez.";
            }
            if ($seen[$key] > 1) {
                continue;
            }
            if (! isset($meal['platillo']) || ! is_string($meal['platillo']) || trim($meal['platillo']) === '') {
                $errors[] = "{$time}: falta el nombre del platillo (campo \"platillo\").";
            }
            if (! isset($meal['alimentos']) || ! is_array($meal['alimentos']) || ! array_is_list($meal['alimentos'])) {
                $errors[] = "{$time}: falta la lista de alimentos (campo \"alimentos\").";

                continue;
            }
            $meals[$time] = $meal['alimentos'];
        }

        foreach ($planTimes as $key => $time) {
            if (! isset($seen[$key])) {
                $errors[] = "Falta el tiempo «{$time}».";
            }
        }

        $kcal = $protein = $fat = $carbs = 0.0;
        $mealsPerFood = [];
        $regional = [];

        foreach ($meals as $time => $items) {
            $planCodes = $this->plan[$time];
            $sums = [];

            foreach ($items as $item) {
                if (! is_array($item) || ! array_key_exists('id', $item) || ! array_key_exists('equivalentes', $item)) {
                    $errors[] = "{$time}: cada alimento debe tener \"id\" y \"equivalentes\".";

                    continue;
                }
                $id = filter_var($item['id'], FILTER_VALIDATE_INT);
                $food = $id === false ? null : $this->foods->get($id);
                if ($food === null) {
                    $errors[] = "{$time}: el id ".json_encode($item['id'], JSON_UNESCAPED_UNICODE).' no existe en la lista de alimentos (alimento inventado).';

                    continue;
                }

                if (in_array((int) $food->id, $this->excludedIds, true)) {
                    $errors[] = "{$time}: «{$food->name}» (id {$food->id}) está excluido para este paciente.";
                } elseif ($this->vegetarian && ! $food->is_vegetarian) {
                    $errors[] = "{$time}: «{$food->name}» (id {$food->id}) no es vegetariano y el paciente es vegetariano.";
                }

                $eq = $item['equivalentes'];
                if (! is_int($eq) && ! is_float($eq) && ! (is_string($eq) && is_numeric($eq))) {
                    $errors[] = "{$time}: los equivalentes de «{$food->name}» deben ser un número.";

                    continue;
                }
                $eq = (float) $eq;
                if ($eq <= 0) {
                    $errors[] = "{$time}: «{$food->name}» tiene ".self::fmt($eq).' equivalentes; deben ser mayores que 0.';

                    continue;
                }
                if (abs($eq * 2 - round($eq * 2)) > self::EPSILON) {
                    $errors[] = "{$time}: «{$food->name}» tiene ".self::fmt($eq).' equivalentes; deben ser múltiplos de 0.5.';
                }

                $kcal += $food->kcal * $eq;
                $protein += $food->protein_g * $eq;
                $fat += $food->fat_g * $eq;
                $carbs += $food->carbs_g * $eq;
                if ($food->region === 'yucateco') {
                    $regional[$food->id] = true;
                }

                if ($food->smae_subgroup_code === self::FREE_CODE) {
                    continue;
                }
                $mealsPerFood[$food->id][$time] = true;

                $code = $this->planCodeFor($food, $planCodes);
                if ($code === null) {
                    $errors[] = "{$time}: «{$food->name}» es del subgrupo {$this->label($food->smae_subgroup_code)} [{$food->smae_subgroup_code}], que el plan no tiene en este tiempo.";

                    continue;
                }
                $sums[$code] = ($sums[$code] ?? 0) + $eq;
            }

            foreach ($planCodes as $code => $expected) {
                $actual = $sums[$code] ?? 0.0;
                if (abs($actual - $expected) > self::EPSILON) {
                    $errors[] = "{$time}: {$this->label($code)} [{$code}] suma ".self::fmt($actual).' equivalentes; el plan pide '.self::fmt($expected).'.';
                }
            }
        }

        $warnings = [];
        foreach ($mealsPerFood as $id => $times) {
            if (count($times) > self::MAX_REPEATS) {
                $warnings[] = "«{$this->foods[$id]->name}» aparece en ".count($times).' tiempos de comida; conviene variar.';
            }
        }
        if ($this->planKcal > 0 && abs($kcal - $this->planKcal) / $this->planKcal > self::KCAL_TOLERANCE) {
            $warnings[] = sprintf(
                'Las kcal reales de los alimentos elegidos (%s) se desvían %s %% de las del plan (%s).',
                number_format($kcal), number_format(abs($kcal - $this->planKcal) / $this->planKcal * 100), number_format($this->planKcal),
            );
        }
        if ($this->region === 'yucateco' && count($regional) < self::MIN_REGIONAL) {
            $warnings[] = 'El paciente prefiere comida yucateca y el menú tiene '.count($regional).' alimento(s) regional(es); se recomiendan al menos '.self::MIN_REGIONAL.'.';
        }

        return new MenuValidation($errors === [], array_values(array_unique($errors)), $warnings, round($kcal, 1), round($protein, 1), round($fat, 1), round($carbs, 1));
    }

    private function invalid(array $errors): MenuValidation
    {
        return new MenuValidation(false, $errors, []);
    }

    private static function key(string $time): string
    {
        return mb_strtolower(trim($time));
    }

    /** 1.5 → "1.5", 2.0 → "2". */
    public static function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
