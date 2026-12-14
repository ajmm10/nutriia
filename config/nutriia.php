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
    // Proxies de confianza delante de la app ("*" en Railway) para que las URL salgan con https.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'ai_provider' => env('NUTRIIA_AI_PROVIDER', 'simulated'),

    'anthropic_key' => env('ANTHROPIC_API_KEY'),

    'anthropic_model' => env('NUTRIIA_AI_MODEL', 'claude-sonnet-5-5'),

    // Modelo de respaldo (parámetro "fallbacks" de Anthropic, en beta): si el modelo rechaza la
    // petición por sus filtros de seguridad, la API la reintenta en otro modelo dentro de la misma
    // llamada. Apagado por defecto. Para activarlo, en el .env del servidor:
    //     NUTRIIA_AI_FALLBACKS=true
    // (envía "fallbacks": "default" y el encabezado anthropic-beta: server-side-fallback-2026-07-01).
    // Si la API responde 400 con esto activado, vuelve a ponerlo en false.
    'anthropic_fallbacks' => (bool) env('NUTRIIA_AI_FALLBACKS', false),

    'max_tokens' => 8000,

    // Segundos de espera por respuesta.
    'timeout' => 90,

    // Reintentos cuando el menú no pasa la validación (se reenvían los errores a la IA).
    'max_retries' => 1,

    // Solo proveedor simulado: el primer intento sale con un error para probar el reintento.
    'simulated_fail_first' => (bool) env('NUTRIIA_AI_SIMULATED_FAIL_FIRST', false),

];
