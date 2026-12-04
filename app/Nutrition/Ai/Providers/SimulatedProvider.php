<?php

namespace App\Nutrition\Ai\Providers;

use App\Models\Food;
use App\Nutrition\Ai\MenuValidator;
use Illuminate\Support\Str;

/**
 * Proveedor sin internet para desarrollo y pruebas: arma un menú válido de forma determinista
 * eligiendo, para cada código del plan, un alimento permitido que cuente para él.
 * Con $failFirst el primer intento sale con un error de suma, para probar el reintento.
 */
class SimulatedProvider implements MenuProvider
{
    private int $calls = 0;

    private int $promptLength = 0;

    public function __construct(
        private readonly MenuValidator $context,
        private readonly bool $failFirst = false,
    ) {}

    public function name(): string
    {
        return 'simulated';
    }

    public function model(): string
    {
        return 'simulado';
    }

    public function start(string $system, string $message): AiResponse
    {
        $this->calls = 0;
        $this->promptLength = mb_strlen($system.$message);

        return $this->respond();
    }

    public function retry(array $errors): AiResponse
    {
        $this->promptLength += mb_strlen(implode("\n", $errors));

        return $this->respond();
    }

    private function respond(): AiResponse
    {
        $this->calls++;
        $menu = $this->buildMenu();

        if ($this->failFirst && $this->calls === 1 && isset($menu['tiempos'][0]['alimentos'][0])) {
            $menu['tiempos'][0]['alimentos'][0]['equivalentes'] += 0.5;
        }

        return new AiResponse(
            menu: $menu,
            inputTokens: intdiv($this->promptLength, 4),
            outputTokens: intdiv(mb_strlen(json_encode($menu, JSON_UNESCAPED_UNICODE)), 4),
            latencyMs: 0,
        );
    }

    private function buildMenu(): array
    {
        $allowed = $this->context->allowedFoods()
            ->reject(fn (Food $f) => $f->smae_subgroup_code === MenuValidator::FREE_CODE)
            ->sortBy([
                fn (Food $a, Food $b) => $this->context->region === 'yucateco'
                    ? ($b->region === 'yucateco') <=> ($a->region === 'yucateco')
                    : 0,
                fn (Food $a, Food $b) => $a->id <=> $b->id,
            ])->values();

        $uses = [];
        $tiempos = [];
        $mealIndex = 0;
        foreach ($this->context->plan as $time => $codes) {
            $items = [];
            foreach ($codes as $code => $eq) {
                $members = $this->context->memberCodes($code);
                $pool = $allowed->filter(fn (Food $f) => in_array($f->smae_subgroup_code, $members, true))->values();
                if ($pool->isEmpty()) {
                    continue;
                }
                // Rota por tiempo de comida y evita repetir un alimento en más de dos tiempos.
                $food = null;
                for ($i = 0; $i < $pool->count(); $i++) {
                    $candidate = $pool[($mealIndex + $i) % $pool->count()];
                    if (($uses[$candidate->id] ?? 0) < MenuValidator::MAX_REPEATS) {
                        $food = $candidate;
                        break;
                    }
                }
                $food ??= $pool[$mealIndex % $pool->count()];
                $uses[$food->id] = ($uses[$food->id] ?? 0) + 1;
                $items[] = ['food' => $food, 'equivalentes' => $eq];
            }

            $names = array_map(fn ($item) => Str::lower($item['food']->name), array_slice($items, 0, 2));
            $tiempos[] = [
                'tiempo' => $time,
                'platillo' => $names === [] ? $time : Str::ucfirst(implode(' con ', $names)),
                'alimentos' => array_map(fn ($item) => ['id' => $item['food']->id, 'equivalentes' => $item['equivalentes']], $items),
            ];
            $mealIndex++;
        }

        return ['tiempos' => $tiempos];
    }
}
