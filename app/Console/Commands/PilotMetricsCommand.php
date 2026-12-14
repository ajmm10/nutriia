<?php

namespace App\Console\Commands;

use App\Nutrition\PilotMetrics;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/** Métricas del piloto de todos los nutriólogos, sin datos de pacientes. */
class PilotMetricsCommand extends Command
{
    protected $signature = 'nutriia:metricas {--desde= : Fecha inicial (AAAA-MM-DD)} {--hasta= : Fecha final (AAAA-MM-DD)} {--csv : Exporta a storage/app/metricas_piloto.csv y generaciones_piloto.csv}';

    protected $description = 'Muestra las métricas del piloto (todos los nutriólogos y por nutriólogo) y opcionalmente las exporta a CSV';

    /** Etiqueta de cada métrica; el orden es el de la tabla y el de las columnas del CSV. */
    private const LABELS = [
        'generations_total' => 'Menús generados con IA',
        'generations_failed' => 'Generaciones fallidas',
        'valid_first_try_pct' => '% válidos a la primera',
        'valid_final_pct' => '% válidos al final',
        'avg_attempts' => 'Intentos promedio',
        'avg_latency_s' => 'Latencia promedio (s)',
        'avg_input_tokens' => 'Tokens de entrada (prom.)',
        'avg_output_tokens' => 'Tokens de salida (prom.)',
        'ai_menus_approved' => 'Menús de IA aprobados',
        'ai_approved_unchanged_pct' => '% aprobados sin cambios',
        'ai_approved_changed_pct' => '% aprobados con cambios',
        'avg_minutes_to_approval' => 'Minutos hasta aprobar (prom.)',
        'menus_ai_total' => 'Menús IA creados',
        'menus_ai_approved' => 'Menús IA aprobados (origen)',
        'menus_auto_total' => 'Menús de platillos creados',
        'menus_auto_approved' => 'Menús de platillos aprobados',
        'patients_created' => 'Pacientes creados',
        'consultations_created' => 'Consultas creadas',
        'plans_created' => 'Planes creados',
    ];

    public function handle(PilotMetrics $metrics): int
    {
        try {
            $from = $this->option('desde') ? Carbon::parse($this->option('desde')) : null;
            $to = $this->option('hasta') ? Carbon::parse($this->option('hasta')) : null;
        } catch (Throwable) {
            $this->error('Fecha no válida. Usa el formato AAAA-MM-DD, por ejemplo --desde=2026-12-01.');

            return self::FAILURE;
        }

        $this->info('Periodo: '.($from?->toDateString() ?? 'inicio').' a '.($to?->toDateString() ?? 'hoy'));

        $scopes = ['todos' => ['name' => 'Todos los nutriólogos', 'data' => $this->flat($metrics->summary(null, $from, $to))]];
        foreach ($metrics->perNutritionist($from, $to) as $id => $row) {
            $scopes[(string) $id] = ['name' => 'Nutriólogo #'.$id, 'data' => $this->flat($row['metrics'])];
        }

        foreach ($scopes as $scope) {
            $this->newLine();
            $this->line('<options=bold>'.$scope['name'].'</>');
            $this->table(['Métrica', 'Valor'], collect(self::LABELS)
                ->map(fn ($label, $key) => [$label, $scope['data'][$key] ?? '—'])->values()->all());
        }

        if ($this->option('csv')) {
            $this->exportCsv($metrics, $scopes, $from, $to);
        }

        return self::SUCCESS;
    }

    /** @return array<string, int|float|null> */
    private function flat(array $m): array
    {
        $m['menus_ai_total'] = $m['origin']['ai']['total'];
        $m['menus_ai_approved'] = $m['origin']['ai']['approved'];
        $m['menus_auto_total'] = $m['origin']['auto']['total'];
        $m['menus_auto_approved'] = $m['origin']['auto']['approved'];

        return $m;
    }

    private function exportCsv(PilotMetrics $metrics, array $scopes, ?CarbonInterface $from, ?CarbonInterface $to): void
    {
        $dir = storage_path('app');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Una fila por alcance ("todos" o el id del nutriólogo).
        $summary = fopen($dir.'/metricas_piloto.csv', 'w');
        fputcsv($summary, ['alcance', ...array_keys(self::LABELS)], escape: '');
        foreach ($scopes as $id => $scope) {
            fputcsv($summary, [$id, ...array_map(fn ($key) => $scope['data'][$key] ?? '', array_keys(self::LABELS))], escape: '');
        }
        fclose($summary);

        // Una fila por uso de la IA, sin pacientes: solo ids, fechas y números.
        $rows = fopen($dir.'/generaciones_piloto.csv', 'w');
        fputcsv($rows, ['fecha', 'nutriologo_id', 'intentos', 'valido_primer_intento', 'valido_final', 'latencia_ms', 'tokens_entrada', 'tokens_salida', 'aprobado', 'editado'], escape: '');
        $yn = fn (?bool $v) => $v === null ? '' : ($v ? 'si' : 'no');
        foreach ($metrics->generations(null, $from, $to)->reverse() as $g) {
            fputcsv($rows, [
                $g['date']->format('Y-m-d H:i:s'), $g['nutritionist_id'], $g['attempts'],
                $yn($g['valid_first_try']), $yn($g['valid_final']), $g['latency_ms'],
                $g['input_tokens'], $g['output_tokens'], $yn($g['approved']), $yn($g['approved'] ? $g['edited'] : null),
            ], escape: '');
        }
        fclose($rows);

        $this->newLine();
        $this->info('CSV generados en '.$dir.': metricas_piloto.csv y generaciones_piloto.csv');
    }
}
