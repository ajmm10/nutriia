<?php

namespace App\Nutrition\Ai;

use App\Models\AiGeneration;
use App\Models\Menu;

/** Resultado de AiMenuGenerator::generate(). Si no es válido, no se guardó ningún menú. */
class AiMenuResult
{
    public function __construct(
        public readonly ?Menu $menu,
        public readonly bool $valid,
        public readonly array $errors,
        public readonly array $warnings,
        public readonly AiGeneration $generation,
    ) {}
}
