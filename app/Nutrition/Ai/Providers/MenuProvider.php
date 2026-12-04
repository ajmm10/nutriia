<?php

namespace App\Nutrition\Ai\Providers;

/** Proveedor de IA que propone un menú. Mantiene la conversación entre start() y retry(). */
interface MenuProvider
{
    /** Primer intento. */
    public function start(string $system, string $message): AiResponse;

    /**
     * Reintento: reenvía a la IA los errores de validación del intento anterior.
     *
     * @param  array<int, string>  $errors
     */
    public function retry(array $errors): AiResponse;

    /** Nombre corto para las métricas: "anthropic", "simulated". */
    public function name(): string;

    public function model(): string;
}
