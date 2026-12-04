<?php

/*
|--------------------------------------------------------------------------
| NutriIA: menú con IA
|--------------------------------------------------------------------------
| La IA solo sugiere qué alimentos usar; el código valida y calcula todo.
| La llave de la API vive SOLO en el .env del servidor: nunca en el código.
*/

return [

    // 'simulated' (sin internet, para desarrollo y pruebas) o 'anthropic'.
    'ai_provider' => env('NUTRIIA_AI_PROVIDER', 'simulated'),

    'anthropic_key' => env('ANTHROPIC_API_KEY'),

    'anthropic_model' => env('NUTRIIA_AI_MODEL', 'claude-sonnet-5-5'),

    // Si el modelo rechaza la petición por sus filtros de seguridad, la API la reintenta
    // en un modelo de respaldo (parámetro "fallbacks"). Se puede apagar si da problemas.
    'anthropic_fallbacks' => (bool) env('NUTRIIA_AI_FALLBACKS', true),

    'max_tokens' => 8000,

    // Segundos de espera por respuesta.
    'timeout' => 90,

    // Reintentos cuando el menú no pasa la validación (se reenvían los errores a la IA).
    'max_retries' => 1,

    // Solo proveedor simulado: el primer intento sale con un error para probar el reintento.
    'simulated_fail_first' => (bool) env('NUTRIIA_AI_SIMULATED_FAIL_FIRST', false),

];
