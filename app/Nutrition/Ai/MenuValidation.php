<?php

namespace App\Nutrition\Ai;

/** Resultado de validar un menú contra el plan. Los nutrimentos los calcula el código con el catálogo SMAE. */
class MenuValidation
{
    /**
     * @param  array<int, string>  $errors  el menú no es válido si hay al menos uno
     * @param  array<int, string>  $warnings  válido, pero conviene revisar
     */
    public function __construct(
        public readonly bool $valid,
        public readonly array $errors,
        public readonly array $warnings,
        public readonly float $kcal = 0,
        public readonly float $protein = 0,
        public readonly float $fat = 0,
        public readonly float $carbs = 0,
    ) {}
}
