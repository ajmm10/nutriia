<?php

namespace App\Nutrition\Ai;

use App\Models\AiGeneration;
use App\Models\Menu;
use App\Models\NutritionPlan;
use App\Nutrition\Ai\Providers\AiResponse;
use App\Nutrition\Ai\Providers\AnthropicProvider;
use App\Nutrition\Ai\Providers\MenuProvider;
use App\Nutrition\Ai\Providers\SimulatedProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menú con IA: "la IA sugiere, el nutriólogo decide".
 *
 * prompt → start → valida → (si no es válido y quedan reintentos) retry(errores) → valida.
 * Solo se guarda un menú válido, como borrador con origen 'ai'. Cada uso queda registrado
 * en AiGeneration (métricas del piloto), sea válido o no.
 */
class AiMenuGenerator
{
    public function generate(NutritionPlan $plan): AiMenuResult
    {
        $plan->loadMissing(['equivalents', 'patient']);
        $validator = MenuValidator::forPlan($plan);
        $prompt = MenuPrompt::build($plan, $validator);
        $provider = null;

        $stats = ['attempts' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'latency_ms' => 0];
        $log = [];
        $validFirstTry = false;

        try {
            $provider = $this->provider($validator);
            $response = $provider->start($prompt->system, $prompt->message);
            $result = $this->check($validator, $response, $stats, $log);
            $validFirstTry = $result->valid;

            $retries = (int) config('nutriia.max_retries', 1);
            for ($i = 0; $i < $retries && ! $result->valid; $i++) {
                $response = $provider->retry($result->errors);
                $result = $this->check($validator, $response, $stats, $log);
            }
        } catch (Throwable $e) {
            $message = self::friendlyMessage($e);
            $log[] = ['attempt' => $stats['attempts'] + 1, 'errors' => [$message]];
            $this->record($plan, $plan, $provider, $stats, $validFirstTry, false, $log);

            throw new AiMenuException($message, 0, $e);
        }

        $menu = $result->valid ? $this->save($plan, $validator, $response->menu) : null;
        $generation = $this->record($plan, $menu ?? $plan, $provider, $stats, $validFirstTry, $result->valid, $log);

        return new AiMenuResult($menu, $result->valid, $result->errors, $result->warnings, $generation);
    }

    protected function provider(MenuValidator $validator): MenuProvider
    {
        return match (config('nutriia.ai_provider')) {
            'anthropic' => new AnthropicProvider(
                (string) config('nutriia.anthropic_key'),
                (string) config('nutriia.anthropic_model'),
                (int) config('nutriia.max_tokens', 8000),
                (int) config('nutriia.timeout', 90),
                (bool) config('nutriia.anthropic_fallbacks', false),
            ),
            'simulated' => new SimulatedProvider($validator, (bool) config('nutriia.simulated_fail_first', false)),
            default => throw new AiMenuException('El proveedor de IA configurado (NUTRIIA_AI_PROVIDER) no es válido.'),
        };
    }

    private function check(MenuValidator $validator, AiResponse $response, array &$stats, array &$log): MenuValidation
    {
        $stats['attempts']++;
        $stats['input_tokens'] += $response->inputTokens;
        $stats['output_tokens'] += $response->outputTokens;
        $stats['latency_ms'] += $response->latencyMs;

        $result = $validator->validate($response->menu);
        if (! $result->valid) {
            $log[] = ['attempt' => $stats['attempts'], 'errors' => $result->errors];
        }

        return $result;
    }

    /** Guarda el menú como borrador IA; reemplaza solo los borradores IA anteriores del plan. */
    private function save(NutritionPlan $plan, MenuValidator $validator, array $data): Menu
    {
        // Orden y nombre canónico de cada tiempo según el plan.
        $order = [];
        foreach ($plan->equivalents as $row) {
            $key = mb_strtolower(trim($row->meal_time));
            $order[$key] ??= ['name' => $row->meal_time, 'order' => (int) $row->meal_order];
        }

        return DB::transaction(function () use ($plan, $data, $order) {
            $plan->menus()->where('origin', 'ai')->where('status', 'draft')->get()->each->delete();

            $menu = $plan->menus()->create(['origin' => 'ai', 'status' => 'draft', 'edited_after_ai' => false]);
            foreach ($data['tiempos'] as $meal) {
                $time = $order[mb_strtolower(trim($meal['tiempo']))];
                $row = $menu->meals()->create([
                    'meal_time' => $time['name'],
                    'dish_name' => trim($meal['platillo']),
                    'meal_order' => $time['order'],
                ]);
                foreach ($meal['alimentos'] as $item) {
                    $row->items()->create(['food_id' => (int) $item['id'], 'equivalents' => (float) $item['equivalentes']]);
                }
            }

            return $menu;
        });
    }

    private function record(NutritionPlan $plan, Model $generatable, ?MenuProvider $provider, array $stats, bool $validFirstTry, bool $validFinal, array $log): AiGeneration
    {
        $generation = new AiGeneration([
            'nutritionist_id' => $plan->patient->nutritionist_id,
            'provider' => mb_substr($provider?->name() ?? (string) config('nutriia.ai_provider'), 0, 20),
            'model' => mb_substr($provider?->model() ?? (string) config('nutriia.anthropic_model'), 0, 60),
            'attempts' => max(1, $stats['attempts']),
            'valid_first_try' => $validFirstTry,
            'valid_final' => $validFinal,
            'errors' => $log === [] ? null : $log,
            'input_tokens' => $stats['input_tokens'],
            'output_tokens' => $stats['output_tokens'],
            'latency_ms' => $stats['latency_ms'],
        ]);
        $generation->generatable()->associate($generatable);
        $generation->save();

        return $generation;
    }

    /** Mensaje en español para el nutriólogo; nunca incluye datos del paciente ni la llave. */
    private static function friendlyMessage(Throwable $e): string
    {
        return match (true) {
            $e instanceof AiMenuException => $e->getMessage(),
            $e instanceof ConnectionException => 'No se pudo conectar con el servicio de IA o tardó demasiado en responder. Intenta de nuevo en unos minutos.',
            $e instanceof RequestException => match (true) {
                in_array($e->response->status(), [401, 403], true) => 'El servicio de IA rechazó la llave de la API. Revisa la configuración del servidor.',
                $e->response->status() === 429 => 'El servicio de IA está saturado en este momento. Intenta de nuevo en unos minutos.',
                $e->response->status() >= 500 => 'El servicio de IA no está disponible en este momento. Intenta de nuevo más tarde.',
                default => 'El servicio de IA no aceptó la solicitud (error '.$e->response->status().'). Intenta de nuevo o avisa al administrador.',
            },
            // Solo tipo y lugar: el mensaje de la excepción podría traer datos del paciente.
            default => tap('Ocurrió un error inesperado al generar el menú con IA. Intenta de nuevo.', fn () => Log::error('Error inesperado al generar el menú con IA', [
                'tipo' => $e::class,
                'archivo' => $e->getFile().':'.$e->getLine(),
            ])),
        };
    }
}
