<?php

namespace App\Nutrition\Ai;

use App\Models\Food;
use App\Models\NutritionPlan;
use App\Models\Patient;

/**
 * Prompt para que la IA proponga un menú a partir del plan de equivalentes.
 *
 * PRIVACIDAD: no se envían nombre, teléfono, correo ni antecedentes del paciente.
 * Solo sexo, edad, objetivo, restricciones, el plan y la lista de alimentos permitidos.
 */
class MenuPrompt
{
    public const TOOL_NAME = 'entregar_menu';

    public const SYSTEM = <<<'TXT'
Eres el asistente de un nutriólogo mexicano. Propones el menú de un día para un paciente a partir de su plan de alimentación por equivalentes del SMAE. El nutriólogo revisa y decide; tú solo sugieres.

Reglas obligatorias:
1. Usa SOLO alimentos de la lista que te doy, identificados por su id. No inventes alimentos ni ids.
2. En cada tiempo de comida, la suma de equivalentes de cada subgrupo debe ser EXACTAMENTE la que pide el plan: ni más ni menos.
3. Cada alimento cuenta solo para su propio subgrupo, o para el grupo combinado del plan que lo incluye. No uses alimentos de subgrupos que ese tiempo no tiene. Los alimentos libres en energía [LIB] no cuentan y puedes usarlos con moderación.
4. Los equivalentes de cada alimento son mayores que 0 y múltiplos de 0.5 (0.5, 1, 1.5, 2…). Puedes repartir los equivalentes de un subgrupo entre varios alimentos.
5. NO calcules calorías, gramos ni macronutrimentos: eso lo hace el sistema.
6. Arma combinaciones realistas de la cocina mexicana (yucateca cuando se pida), variadas a lo largo del día; evita repetir el mismo alimento en más de dos tiempos.
7. Ponle a cada tiempo un nombre corto de platillo que use solo los alimentos elegidos.
8. Respeta las restricciones del paciente.
9. Incluye cada tiempo de comida del plan exactamente una vez, con el mismo nombre.

Entrega el menú llamando a la herramienta entregar_menu. No escribas el menú como texto.
TXT;

    public function __construct(
        public readonly string $system,
        public readonly string $message,
    ) {}

    public static function build(NutritionPlan $plan, MenuValidator $validator): self
    {
        $patient = $plan->patient;

        return new self(self::SYSTEM, implode("\n\n", [
            self::patientSection($plan, $patient, $validator),
            self::planSection($validator),
            self::foodSection($validator),
            'Propón el menú y entrégalo con la herramienta '.self::TOOL_NAME.'.',
        ]));
    }

    /** Herramienta con el JSON Schema del menú. */
    public static function tool(): array
    {
        return [
            'name' => self::TOOL_NAME,
            'description' => 'Entrega el menú del día propuesto: un elemento por cada tiempo de comida del plan, con el nombre del platillo y los alimentos (id de la lista y equivalentes, múltiplos de 0.5).',
            'strict' => true,
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['tiempos'],
                'properties' => [
                    'tiempos' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['tiempo', 'platillo', 'alimentos'],
                            'properties' => [
                                'tiempo' => ['type' => 'string', 'description' => 'Nombre del tiempo de comida, igual que en el plan.'],
                                'platillo' => ['type' => 'string', 'description' => 'Nombre corto del platillo.'],
                                'alimentos' => [
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['id', 'equivalentes'],
                                        'properties' => [
                                            'id' => ['type' => 'integer', 'description' => 'id del alimento en la lista.'],
                                            'equivalentes' => ['type' => 'number', 'description' => 'Múltiplo de 0.5, mayor que 0.'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private static function patientSection(NutritionPlan $plan, Patient $patient, MenuValidator $validator): string
    {
        $age = $plan->age_years ?: $patient->age();
        $lines = ['## Paciente', "Sexo: {$patient->sexLabel()}. Edad: {$age} años."];
        if (filled($patient->goal)) {
            $lines[] = "Objetivo: {$patient->goal}.";
        }

        $lines[] = '';
        $lines[] = '## Restricciones';
        $lines[] = $validator->vegetarian
            ? '- Vegetariano: sí. La lista ya contiene solo alimentos vegetarianos.'
            : '- Vegetariano: no.';
        $lines[] = $validator->region === 'yucateco'
            ? '- Preferencia: comida yucateca. Usa al menos '.MenuValidator::MIN_REGIONAL.' alimentos marcados [yucateco] y nombres de platillos de la región cuando sea posible.'
            : '- Preferencia regional: ninguna (cocina mexicana en general).';

        $excluded = $validator->foods->only($validator->excludedIds)->pluck('name')->sort()->values()->all();
        $lines[] = $excluded === []
            ? '- Alimentos excluidos: ninguno.'
            : '- Alimentos excluidos (alergia, intolerancia o no le gustan; no los uses ni sus derivados): '.implode(', ', $excluded).'.';

        return implode("\n", $lines);
    }

    private static function planSection(MenuValidator $validator): string
    {
        $lines = ['## Plan por tiempo de comida (equivalentes que debe sumar cada tiempo)'];
        foreach ($validator->plan as $time => $codes) {
            $parts = [];
            foreach ($codes as $code => $eq) {
                $parts[] = "{$validator->label($code)} [{$code}]: ".MenuValidator::fmt($eq);
            }
            $lines[] = "{$time}: ".implode(', ', $parts);
        }

        $combined = collect($validator->plan)->flatMap(fn ($codes) => array_keys($codes))->unique()
            ->filter(fn ($code) => $validator->subgroups->get($code)?->is_combined);
        foreach ($combined as $code) {
            $lines[] = "[{$code}] es un grupo combinado: cuenta cualquier alimento de ".implode(', ', $validator->memberCodes($code)).'.';
        }

        return implode("\n", $lines);
    }

    private static function foodSection(MenuValidator $validator): string
    {
        $codes = collect($validator->plan)->flatMap(fn ($codes) => array_keys($codes))->unique()
            ->sortBy(fn ($code) => $validator->subgroups->get($code)?->sort_order ?? 999)
            ->values()->push(MenuValidator::FREE_CODE)->unique();

        $allowed = $validator->allowedFoods();
        $lines = ['## Alimentos permitidos (id | nombre | porción de 1 equivalente)'];
        foreach ($codes as $code) {
            $members = $validator->memberCodes($code);
            $foods = $allowed->filter(fn (Food $f) => in_array($f->smae_subgroup_code, $members, true))->sortBy('id');
            $title = $code === MenuValidator::FREE_CODE
                ? "### {$validator->label($code)} [{$code}] (no cuentan para las sumas)"
                : "### {$validator->label($code)} [{$code}]";
            $lines[] = '';
            $lines[] = $title;
            if ($foods->isEmpty()) {
                $lines[] = '(sin alimentos permitidos)';
            }
            foreach ($foods as $food) {
                $tag = $food->region === 'yucateco' ? ' [yucateco]' : '';
                $lines[] = "{$food->id} | {$food->name}{$tag} | {$food->portion()}";
            }
        }

        return implode("\n", $lines);
    }
}
