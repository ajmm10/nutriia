<?php

namespace App\Nutrition\Ai\Providers;

/** Respuesta de un proveedor de IA: el menú tal como llegó (sin validar) y sus métricas. */
class AiResponse
{
    public function __construct(
        public readonly array $menu,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly int $latencyMs = 0,
    ) {}
}
