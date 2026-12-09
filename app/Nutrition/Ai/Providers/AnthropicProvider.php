<?php

namespace App\Nutrition\Ai\Providers;

use App\Nutrition\Ai\AiMenuException;
use App\Nutrition\Ai\MenuPrompt;
use Illuminate\Support\Facades\Http;

/**
 * Menú con la API de mensajes de Anthropic, vía el Http facade de Laravel (sin SDK).
 *
 * El menú llega en el bloque tool_use de la herramienta entregar_menu. El modelo solo acepta
 * tool_choice "auto" (no "tool" ni "any"), así que el prompt le pide usar la herramienta y,
 * si responde en texto, se lee el JSON del texto como respaldo.
 */
class AnthropicProvider implements MenuProvider
{
    public const URL = 'https://api.anthropic.com/v1/messages';

    public const VERSION = '2023-06-01';

    public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private string $system = '';

    /** @var array<int, array{role: string, content: mixed}> historial de la conversación */
    private array $messages = [];

    /** id del último bloque tool_use, para responder con tool_result en el reintento. */
    private ?string $lastToolUseId = null;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly int $maxTokens = 8000,
        private readonly int $timeout = 90,
        private readonly bool $fallbacks = false,
    ) {
        if (trim($apiKey) === '') {
            throw new AiMenuException('Falta configurar la llave de la API de IA (ANTHROPIC_API_KEY) en el servidor.');
        }
    }

    public function name(): string
    {
        return 'anthropic';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function start(string $system, string $message): AiResponse
    {
        $this->system = $system;
        $this->messages = [['role' => 'user', 'content' => $message]];
        $this->lastToolUseId = null;

        return $this->send();
    }

    public function retry(array $errors): AiResponse
    {
        $feedback = 'El menú no es válido. Corrige estos errores y vuelve a entregar el menú COMPLETO con la herramienta '.MenuPrompt::TOOL_NAME.":\n- ".implode("\n- ", $errors);

        $this->messages[] = $this->lastToolUseId
            ? ['role' => 'user', 'content' => [[
                'type' => 'tool_result',
                'tool_use_id' => $this->lastToolUseId,
                'is_error' => true,
                'content' => $feedback,
            ]]]
            : ['role' => 'user', 'content' => $feedback];

        return $this->send();
    }

    private function send(): AiResponse
    {
        $payload = [
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'system' => $this->system,
            'tools' => [MenuPrompt::tool()],
            'tool_choice' => ['type' => 'auto'],
            'messages' => $this->messages,
        ];
        $headers = ['x-api-key' => $this->apiKey, 'anthropic-version' => self::VERSION];
        if ($this->fallbacks) {
            $payload['fallbacks'] = 'default';
            $headers['anthropic-beta'] = self::FALLBACK_BETA;
        }

        $started = hrtime(true);
        $response = Http::withHeaders($headers)
            ->acceptJson()
            ->timeout($this->timeout)
            ->post(self::URL, $payload)
            ->throw();
        $latency = (int) round((hrtime(true) - $started) / 1e6);

        $content = $response->json('content') ?? [];
        // El historial guarda la respuesta tal cual (incluidos bloques de razonamiento) para el reintento.
        $this->messages[] = ['role' => 'assistant', 'content' => $content];

        $this->lastToolUseId = null;
        $menu = null;
        $text = '';
        foreach ($content as $block) {
            $type = $block['type'] ?? null;
            if ($type === 'tool_use' && ($block['name'] ?? null) === MenuPrompt::TOOL_NAME && $menu === null) {
                $this->lastToolUseId = $block['id'] ?? null;
                $menu = is_array($block['input'] ?? null) ? $block['input'] : [];
            } elseif ($type === 'text') {
                $text .= ($block['text'] ?? '')."\n";
            }
        }

        return new AiResponse(
            menu: $menu ?? self::jsonFromText($text),
            inputTokens: (int) $response->json('usage.input_tokens', 0),
            outputTokens: (int) $response->json('usage.output_tokens', 0),
            latencyMs: $latency,
        );
    }

    /** Respaldo: lee el JSON del menú escrito como texto (con o sin bloque ```json). */
    public static function jsonFromText(string $text): array
    {
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $text, $m)) {
            $candidate = $m[1];
        } else {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            if ($start === false || $end === false || $end < $start) {
                return [];
            }
            $candidate = substr($text, $start, $end - $start + 1);
        }

        $decoded = json_decode($candidate, true);

        return is_array($decoded) ? $decoded : [];
    }
}
